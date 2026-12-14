<?php

namespace App;

interface DestinationClientInterface
{
    public function getName(): string;

    public function createTask(array $payload): array;
}
