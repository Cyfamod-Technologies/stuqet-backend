<?php

namespace Tests\Feature;

use App\Console\Commands\Serve;
use Illuminate\Contracts\Console\Kernel;
use Symfony\Component\Console\Input\ArrayInput;
use Tests\TestCase;

class ServeCommandTest extends TestCase
{
    public function test_artisan_serve_applies_project_upload_limits_to_child_server()
    {
        $command = $this->app->make(Kernel::class)->all()['serve'];
        $this->assertInstanceOf(Serve::class, $command);

        $input = new ArrayInput(['--host' => '127.0.0.1', '--port' => '8000'], $command->getDefinition());
        $inputProperty = new \ReflectionProperty($command, 'input');
        $inputProperty->setAccessible(true);
        $inputProperty->setValue($command, $input);

        $method = new \ReflectionMethod($command, 'serverCommand');
        $method->setAccessible(true);
        $arguments = $method->invoke($command);

        $this->assertSame(['-d', 'upload_max_filesize=10M', '-d', 'post_max_size=12M', '-S', '127.0.0.1:8000'], array_slice($arguments, 1, 6));
        $this->assertFileExists(end($arguments));
    }
}
