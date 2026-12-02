<?php

declare(strict_types=1);

namespace JackBayliss\LaravelPlaywrightDusk\Support;

use RuntimeException;

class Port
{
    /**
     * Find a free local port, using PHP's built-in streams so the sockets extension isn't required.
     */
    public static function find(): int
    {
        $server = @stream_socket_server('tcp://127.0.0.1:0');

        if ($server === false) {
            throw new RuntimeException('Unable to find an available port.');
        }

        $address = (string) stream_socket_get_name($server, false);
        fclose($server);

        $port = (int) substr($address, strrpos($address, ':') + 1);

        if ($port === 0) {
            throw new RuntimeException('Unable to find an available port.');
        }

        return $port;
    }
}
