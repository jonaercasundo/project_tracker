<?php

namespace App\Services;

class ZktecoConnection
{
    private const CONNECT = 1000;

    private const EXIT_SESSION = 1001;

    private const AUTH = 1102;

    private const OK = 2000;

    private const UNAUTHORIZED = 2005;

    private const MAGIC = "\x50\x50\x82\x7d";

    /** @return array{status: string, message: string} */
    public function test(string $ip, int $port, #[\SensitiveParameter] ?string $key): array
    {
        return $this->session($ip, $port, $key, false);
    }

    public function attendance(string $ip, int $port, #[\SensitiveParameter] ?string $key): string
    {
        $result = $this->session($ip, $port, $key, true);
        if (! isset($result['data'])) {
            throw new \DomainException($result['message']);
        }

        return $result['data'];
    }

    /** @return array{status:string,message:string}|array{data:string} */
    private function session(string $ip, int $port, #[\SensitiveParameter] ?string $key, bool $download): array
    {
        $socket = $this->openSocket($ip, $port);
        if (! $socket) {
            return $this->failure("Tracker could not reach $ip:$port. Check the server’s LAN or VPN connection and the G1 Ethernet settings.");
        }

        try {
            stream_set_timeout($socket, $download ? 30 : 3);
            $reply = $this->exchange($socket, self::CONNECT, 0, 0);
            if (! $reply) {
                return $this->failure("TCP connected to $ip:$port, but no valid ZKTeco response arrived.");
            }

            $session = $reply['session'];
            $authenticated = false;
            if ($reply['code'] === self::UNAUTHORIZED) {
                if ($key === null || ! preg_match('/^[0-9]{1,10}$/D', $key) || (int) $key > 4294967295) {
                    return $this->failure('The G1 responded. Enter its numeric Comm Key from PC Connection and test again.');
                }

                $reply = $this->exchange($socket, self::AUTH, $session, 1, $this->credential($key, $session));
                if (! $reply) {
                    return $this->failure('The G1 did not return a valid authentication response.');
                }
                if ($reply['code'] === self::UNAUTHORIZED) {
                    return $this->failure('The G1 rejected the Comm Key. Check PC Connection on the terminal.');
                }
                $authenticated = true;
            }

            if ($reply['code'] !== self::OK) {
                return $this->failure("The G1 declined the connection (response {$reply['code']}).");
            }

            $sequence = $reply['sequence'];
            try {
                if ($download) {
                    $read = function (?int $command = null, string $payload = '') use ($socket, $session, &$sequence): array {
                        if ($command !== null) {
                            $packet = $this->packet($command, $session, ++$sequence, $payload);
                            if (@fwrite($socket, $packet) !== strlen($packet)) {
                                throw new \DomainException('The G1 connection was interrupted.');
                            }
                        }

                        return $this->readFrame($socket, $session, $sequence);
                    };

                    return ['data' => (new ZktecoAttendanceReader)->download($read)];
                }
            } finally {
                @fwrite($socket, $this->packet(self::EXIT_SESSION, $session, $sequence + 1));
            }

            return [
                'status' => 'success',
                'message' => $authenticated
                    ? "The G1 at $ip:$port accepted the Comm Key. Test session closed."
                    : "The G1 at $ip:$port accepted a session without requesting a Comm Key.",
            ];
        } finally {
            fclose($socket);
        }
    }

    /** @return resource|false */
    protected function openSocket(string $ip, int $port): mixed
    {
        return @fsockopen($ip, $port, $errorCode, $errorMessage, 3);
    }

    /**
     * @param  resource  $socket
     * @return array{code: int, checksum: int, session: int, sequence: int}|null
     */
    private function exchange(mixed $socket, int $command, int $session, int $sequence, #[\SensitiveParameter] string $payload = ''): ?array
    {
        $packet = $this->packet($command, $session, $sequence, $payload);
        if (@fwrite($socket, $packet) !== strlen($packet)) {
            return null;
        }

        $frame = @stream_get_contents($socket, 16);
        if (! $frame || strlen($frame) !== 16 || ! str_starts_with($frame, self::MAGIC.pack('V', 8))) {
            return null;
        }

        $reply = unpack('vcode/vchecksum/vsession/vsequence', $frame, 8);
        if (array_sum($reply) % 65535 !== 0 || $reply['sequence'] !== $sequence
            || ($command === self::AUTH && $reply['session'] !== $session)) {
            return null;
        }

        return $reply;
    }

    /**
     * @param  resource  $socket
     * @return array{code:int,data:string}
     */
    private function readFrame(mixed $socket, int $session, int $sequence): array
    {
        $header = @stream_get_contents($socket, 8);
        if (! $header || strlen($header) !== 8 || ! str_starts_with($header, self::MAGIC)) {
            throw new \DomainException('The G1 did not send a complete frame.');
        }
        $size = unpack('V', $header, 4)[1];
        if ($size < 8 || $size > 65544) {
            throw new \DomainException('Unexpected G1 frame size.');
        }
        $body = @stream_get_contents($socket, $size);
        if (! $body || strlen($body) !== $size) {
            throw new \DomainException('Incomplete G1 download. Please retry.');
        }
        $reply = unpack('vcode/vchecksum/vsession/vsequence', $body);
        if (($reply['session'] !== $session && ! ($reply['code'] === 1501 && $reply['session'] === 0)) || $reply['sequence'] !== $sequence || $this->sum($body) % 65535 !== 0) {
            throw new \DomainException('Invalid G1 reply for command '.$sequence.' (code '.$reply['code'].').');
        }

        return ['code' => $reply['code'], 'data' => substr($body, 8)];
    }

    private function sum(#[\SensitiveParameter] string $body): int
    {
        return array_sum(unpack('v*', $body."\0"));
    }

    private function packet(int $command, int $session, int $sequence, #[\SensitiveParameter] string $payload = ''): string
    {
        $body = pack('v4', $command, 0, $session, $sequence).$payload;
        $checksum = 65535 - ($this->sum($body) % 65535);

        return self::MAGIC.pack('V', strlen($body)).pack('v4', $command, $checksum, $session, $sequence).$payload;
    }

    /** ZK standalone protocol challenge response, with a tick byte of 50. */
    private function credential(#[\SensitiveParameter] string $key, int $session): string
    {
        $reversed = bindec(strrev(sprintf('%032b', (int) $key)));
        $bytes = pack('V', $reversed + $session) ^ 'ZKSO';

        return ($bytes[2].$bytes[3]."\0".$bytes[1]) ^ str_repeat(chr(50), 4);
    }

    /** @return array{status: string, message: string} */
    private function failure(string $message): array
    {
        return ['status' => 'failure', 'message' => $message];
    }
}
