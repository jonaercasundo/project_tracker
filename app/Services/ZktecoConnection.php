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
        $socket = $this->openSocket($ip, $port);
        if (! $socket) {
            return $this->failure("Tracker could not reach $ip:$port. Check the server’s LAN or VPN connection and the G1 Ethernet settings.");
        }

        try {
            stream_set_timeout($socket, 3);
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

            @fwrite($socket, $this->packet(self::EXIT_SESSION, $session, $reply['sequence'] + 1));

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

    private function packet(int $command, int $session, int $sequence, #[\SensitiveParameter] string $payload = ''): string
    {
        $body = pack('v4', $command, 0, $session, $sequence).$payload;
        $checksum = 65535 - (array_sum(unpack('v*', $body)) % 65535);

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
