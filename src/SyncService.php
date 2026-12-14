<?php

namespace App;

use DateTimeImmutable;
use DateTimeZone;
use Google\Service\Tasks;
use Google\Service\Tasks\Task;
use Throwable;

class SyncService
{
    /**
     * @param DestinationClientInterface[] $destinations
     */
    public function __construct(
        private array $config,
        private Logger $logger,
        private StateStore $state,
        private GoogleTasksClientFactory $googleFactory,
        private array $destinations
    ) {
    }

    public function baseline(): void
    {
        foreach ($this->config['google_accounts'] as $account) {
            $this->baselineAccount($account);
        }
    }

    public function runOnce(): void
    {
        if ($this->config['baseline_on_first_run'] && !$this->state->hasAnyProcessedRows()) {
            $this->logger->warning('BASELINE_ON_FIRST_RUN is enabled and no state exists. Recording current tasks as seen.');
            $this->baseline();
            return;
        }

        foreach ($this->config['google_accounts'] as $account) {
            $this->syncAccount($account);
        }
    }

    private function baselineAccount(array $account): void
    {
        $service = $this->googleFactory->make($account['token']);
        $lists = $this->getTaskLists($service);
        $count = 0;

        foreach ($lists as $list) {
            foreach ($this->getOpenTasks($service, $list->getId()) as $task) {
                if (!$task->getId()) {
                    continue;
                }

                foreach ($this->destinations as $destination) {
                    $this->state->markDestinationProcessed($account['name'], $list->getId(), $task->getId(), $destination->getName(), null, 'baseline');
                }

                $this->state->markProcessed($account['name'], $list->getId(), $task->getId(), null, 'baseline');
                $count++;
            }
        }

        $this->logger->info(sprintf('Baselined %d open task(s) for %s.', $count, $account['name']));
    }

    private function syncAccount(array $account): void
    {
        $this->logger->info('Checking Google Tasks account: ' . $account['name']);

        try {
            $service = $this->googleFactory->make($account['token']);
            $lists = $this->getTaskLists($service);
        } catch (Throwable $e) {
            $this->logger->error('Failed to initialize Google account ' . $account['name'] . ': ' . $e->getMessage());
            return;
        }

        foreach ($lists as $list) {
            $taskListId = $list->getId();
            $taskListTitle = $list->getTitle() ?: 'Untitled list';

            foreach ($this->getOpenTasks($service, $taskListId) as $task) {
                $this->processTask($service, $account['name'], $taskListId, $taskListTitle, $task);
            }
        }
    }

    private function processTask(Tasks $service, string $accountName, string $taskListId, string $taskListTitle, Task $task): void
    {
        $taskId = (string)$task->getId();
        $title = trim((string)$task->getTitle());

        if ($taskId === '' || $title === '') {
            return;
        }

        if ($this->state->isProcessed($accountName, $taskListId, $taskId)) {
            return;
        }

        if (!$this->config['live_mode']) {
            $destinationNames = implode(', ', array_map(fn (DestinationClientInterface $destination): string => $destination->getName(), $this->destinations));
            $this->logger->info('[dry-run] Would create task in [' . $destinationNames . '] from ' . $accountName . ': ' . $title);

            foreach ($this->destinations as $destination) {
                $this->state->markDestinationProcessed($accountName, $taskListId, $taskId, $destination->getName(), null, 'dry-run');
            }

            $this->state->markProcessed($accountName, $taskListId, $taskId, null, 'dry-run');
            return;
        }

        $createdIds = [];

        try {
            foreach ($this->destinations as $destination) {
                $destinationName = $destination->getName();

                if ($this->state->isDestinationProcessed($accountName, $taskListId, $taskId, $destinationName)) {
                    $this->logger->info('Skipping already-created ' . $destinationName . ' task for Google task: ' . $title);
                    continue;
                }

                $payload = $this->buildDestinationPayload($destinationName, $accountName, $taskListTitle, $task);
                $created = $destination->createTask($payload);
                $destinationTaskId = isset($created['id']) ? (string)$created['id'] : null;

                $this->state->markDestinationProcessed($accountName, $taskListId, $taskId, $destinationName, $destinationTaskId, 'migrated');
                $createdIds[] = $destinationName . ':' . ($destinationTaskId ?: 'unknown');
            }

            $this->completeGoogleTask($service, $taskListId, $taskId);
            $this->state->markProcessed($accountName, $taskListId, $taskId, implode(',', $createdIds), 'migrated');
            $this->logger->info('Migrated to enabled destinations and completed Google task: ' . $title);
        } catch (Throwable $e) {
            $this->logger->error('Failed to migrate Google task "' . $title . '": ' . $e->getMessage());
        }
    }

    private function buildDestinationPayload(string $destination, string $accountName, string $taskListTitle, Task $task): array
    {
        return match ($destination) {
            'todoist' => $this->buildTodoistPayload($accountName, $taskListTitle, $task),
            'ticktick' => $this->buildTickTickPayload($accountName, $taskListTitle, $task),
            default => [],
        };
    }

    private function buildTodoistPayload(string $accountName, string $taskListTitle, Task $task): array
    {
        $payload = [
            'content' => trim((string)$task->getTitle()),
            'description' => $this->buildDescription($accountName, $taskListTitle, $task),
        ];

        if ($this->config['todoist_project_id']) {
            $payload['project_id'] = $this->config['todoist_project_id'];
        }

        if ($this->config['todoist_section_id']) {
            $payload['section_id'] = $this->config['todoist_section_id'];
        }

        $dueDate = $this->googleDueToDate($task->getDue());

        if ($dueDate) {
            $payload['due_date'] = $dueDate;
        }

        return $payload;
    }

    private function buildTickTickPayload(string $accountName, string $taskListTitle, Task $task): array
    {
        $payload = [
            'title' => trim((string)$task->getTitle()),
            'content' => $this->buildDescription($accountName, $taskListTitle, $task),
        ];

        if ($this->config['ticktick_project_id']) {
            $payload['projectId'] = $this->config['ticktick_project_id'];
        }

        $dueDate = $this->googleDueToDate($task->getDue());

        if ($dueDate) {
            $timeZone = new DateTimeZone($this->config['timezone']);
            $now = new DateTimeImmutable('now', $timeZone);

            if ($dueDate === $now->format('Y-m-d')) {
                $dueDateTime = $now->modify('+3 hours');

                if ($dueDateTime->format('Y-m-d') !== $now->format('Y-m-d')) {
                    $dueDateTime = $now->setTime(23, 59, 0);
                } else {
                    $dueDateTime = $dueDateTime->setTime((int)$dueDateTime->format('G'), 0, 0);
                }

                $payload['dueDate'] = $this->dateTimeToTickTickDueDate($dueDateTime);
                $payload['allDay'] = false;
            } else {
                $payload['dueDate'] = $this->dateToTickTickAllDayDueDate($dueDate);
                $payload['allDay'] = true;
            }

            $payload['timeZone'] = $this->config['timezone'];
        }

        return $payload;
    }

    private function buildDescription(string $accountName, string $taskListTitle, Task $task): string
    {
        $descriptionParts = [
            'Migrated from ' . $accountName,
            'Google task list: ' . $taskListTitle,
        ];

        if ($task->getNotes()) {
            $descriptionParts[] = trim($task->getNotes());
        }

        if ($task->getParent()) {
            $descriptionParts[] = 'Google parent task ID: ' . $task->getParent();
        }

        if ($task->getPosition()) {
            $descriptionParts[] = 'Google position: ' . $task->getPosition();
        }

        return implode("\n\n", $descriptionParts);
    }

    private function completeGoogleTask(Tasks $service, string $taskListId, string $taskId): void
    {
        $patch = new Task();
        $patch->setStatus('completed');
        $patch->setCompleted(gmdate('c'));

        $service->tasks->patch($taskListId, $taskId, $patch);
    }

    private function getTaskLists(Tasks $service): array
    {
        $lists = [];
        $pageToken = null;

        do {
            $response = $service->tasklists->listTasklists([
                'maxResults' => 100,
                'pageToken' => $pageToken,
            ]);

            foreach ($response->getItems() ?: [] as $list) {
                $lists[] = $list;
            }

            $pageToken = $response->getNextPageToken();
        } while ($pageToken);

        return $lists;
    }

    private function getOpenTasks(Tasks $service, string $taskListId): array
    {
        $tasks = [];
        $pageToken = null;

        do {
            $response = $service->tasks->listTasks($taskListId, [
                'maxResults' => $this->config['page_size'],
                'pageToken' => $pageToken,
                'showCompleted' => false,
                'showDeleted' => false,
                'showHidden' => false,
            ]);

            foreach ($response->getItems() ?: [] as $task) {
                if ($task->getStatus() === 'needsAction') {
                    $tasks[] = $task;
                }
            }

            $pageToken = $response->getNextPageToken();
        } while ($pageToken);

        return $tasks;
    }

    private function googleDueToDate(?string $googleDue): ?string
    {
        if (!$googleDue) {
            return null;
        }

        if (preg_match('/^(\d{4}-\d{2}-\d{2})/', $googleDue, $matches)) {
            return $matches[1];
        }

        try {
            return (new DateTimeImmutable($googleDue))->format('Y-m-d');
        } catch (Throwable) {
            return null;
        }
    }

    private function dateToTickTickAllDayDueDate(string $date): string
    {
        $timeZone = new DateTimeZone($this->config['timezone']);
        $dateTime = new DateTimeImmutable($date . ' 23:59:00', $timeZone);

        return $this->dateTimeToTickTickDueDate($dateTime);
    }

    private function dateTimeToTickTickDueDate(DateTimeImmutable $dateTime): string
    {
        return $dateTime->format('Y-m-d\TH:i:s.000O');
    }
}
