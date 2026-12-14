<?php

namespace App;

use PDO;

class StateStore
{
    private PDO $pdo;

    public function __construct(string $path)
    {
        $dir = dirname($path);

        if (!is_dir($dir)) {
            mkdir($dir, 0775, true);
        }

        $this->pdo = new PDO('sqlite:' . $path);
        $this->pdo->setAttribute(PDO::ATTR_ERRMODE, PDO::ERRMODE_EXCEPTION);
        $this->migrate();
    }

    public function isProcessed(string $account, string $taskListId, string $taskId): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM processed_tasks WHERE account_name = :account AND tasklist_id = :tasklist AND google_task_id = :task LIMIT 1');
        $stmt->execute([
            ':account' => $account,
            ':tasklist' => $taskListId,
            ':task' => $taskId,
        ]);

        return (bool)$stmt->fetchColumn();
    }

    public function markProcessed(string $account, string $taskListId, string $taskId, ?string $destinationTaskId, string $mode): void
    {
        $stmt = $this->pdo->prepare('INSERT OR REPLACE INTO processed_tasks (account_name, tasklist_id, google_task_id, todoist_task_id, mode, processed_at) VALUES (:account, :tasklist, :task, :destination_task_id, :mode, :processed_at)');
        $stmt->execute([
            ':account' => $account,
            ':tasklist' => $taskListId,
            ':task' => $taskId,
            ':destination_task_id' => $destinationTaskId,
            ':mode' => $mode,
            ':processed_at' => gmdate('c'),
        ]);
    }

    public function isDestinationProcessed(string $account, string $taskListId, string $taskId, string $destination): bool
    {
        $stmt = $this->pdo->prepare('SELECT 1 FROM destination_tasks WHERE account_name = :account AND tasklist_id = :tasklist AND google_task_id = :task AND destination = :destination LIMIT 1');
        $stmt->execute([
            ':account' => $account,
            ':tasklist' => $taskListId,
            ':task' => $taskId,
            ':destination' => $destination,
        ]);

        return (bool)$stmt->fetchColumn();
    }

    public function markDestinationProcessed(string $account, string $taskListId, string $taskId, string $destination, ?string $destinationTaskId, string $mode): void
    {
        $stmt = $this->pdo->prepare('INSERT OR REPLACE INTO destination_tasks (account_name, tasklist_id, google_task_id, destination, destination_task_id, mode, processed_at) VALUES (:account, :tasklist, :task, :destination, :destination_task_id, :mode, :processed_at)');
        $stmt->execute([
            ':account' => $account,
            ':tasklist' => $taskListId,
            ':task' => $taskId,
            ':destination' => $destination,
            ':destination_task_id' => $destinationTaskId,
            ':mode' => $mode,
            ':processed_at' => gmdate('c'),
        ]);
    }

    public function hasAnyProcessedRows(): bool
    {
        return (bool)$this->pdo->query('SELECT 1 FROM processed_tasks LIMIT 1')->fetchColumn();
    }

    private function migrate(): void
    {
        $this->pdo->exec('CREATE TABLE IF NOT EXISTS processed_tasks (
            account_name TEXT NOT NULL,
            tasklist_id TEXT NOT NULL,
            google_task_id TEXT NOT NULL,
            todoist_task_id TEXT NULL,
            mode TEXT NOT NULL,
            processed_at TEXT NOT NULL,
            PRIMARY KEY (account_name, tasklist_id, google_task_id)
        )');

        $this->pdo->exec('CREATE TABLE IF NOT EXISTS destination_tasks (
            account_name TEXT NOT NULL,
            tasklist_id TEXT NOT NULL,
            google_task_id TEXT NOT NULL,
            destination TEXT NOT NULL,
            destination_task_id TEXT NULL,
            mode TEXT NOT NULL,
            processed_at TEXT NOT NULL,
            PRIMARY KEY (account_name, tasklist_id, google_task_id, destination)
        )');
    }
}
