<?php

declare(strict_types=1);

namespace Jackbayliss\LaravelPlaywrightDusk\Support;

use RuntimeException;

class Port
{
    public static function find(): int
    {
        $port = false;

        $sock = socket_create_listen(0);

        if ($sock !== false) {
            socket_getsockname($sock, $addr, $port);
            socket_close($sock);
        }

        if ($port === false) {
            throw new RuntimeException('Unable to find an available port.');
        }

        assert(is_int($port));

        return $port;
    }
}
