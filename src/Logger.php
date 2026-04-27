<?php

namespace App;

class Logger
{
    public function info(string $message): void
    {
        $this->line('INFO', $message);
    }

    public function warning(string $message): void
    {
        $this->line('WARN', $message);
    }

    public function error(string $message): void
    {
        $this->line('ERROR', $message);
    }

    private function line(string $level, string $message): void
    {
        fwrite(STDOUT, sprintf("[%s] %s %s\n", gmdate('c'), $level, $message));
    }
}
