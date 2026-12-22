<?php

declare(strict_types=1);

namespace App\Providers;

use Illuminate\Support\ServiceProvider;
use PhpAmqpLib\Connection\AbstractConnection;
use PhpAmqpLib\Connection\AMQPConnectionConfig;
use PhpAmqpLib\Connection\AMQPConnectionFactory;

class AppServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(AbstractConnection::class, function (): AbstractConnection {
            $config = new AMQPConnectionConfig;
            $config->setHost(config('filedrop.rabbitmq.host'));
            $config->setPort(config('filedrop.rabbitmq.port'));
            $config->setUser(config('filedrop.rabbitmq.user'));
            $config->setPassword(config('filedrop.rabbitmq.password'));
            $config->setVhost(config('filedrop.rabbitmq.vhost'));
            $config->setIsLazy(true);
            $config->setConnectionTimeout(3);
            $config->setReadTimeout(5);
            $config->setWriteTimeout(5);
            $config->setChannelRPCTimeout(5);

            return AMQPConnectionFactory::create($config);
        });
    }
}
