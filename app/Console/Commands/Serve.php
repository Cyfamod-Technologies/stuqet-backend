<?php

namespace App\Console\Commands;

use Illuminate\Foundation\Console\ServeCommand;

class Serve extends ServeCommand
{
    protected function serverCommand()
    {
        $command = parent::serverCommand();

        // Apply to the child PHP server, without changing the machine's PHP config.
        array_splice($command, 1, 0, [
            '-d', 'upload_max_filesize=10M',
            '-d', 'post_max_size=12M',
        ]);

        return $command;
    }
}
