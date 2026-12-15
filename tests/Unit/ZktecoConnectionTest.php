<?php

use App\Services\ZktecoConnection;

it('checks the G1 challenge and closes authenticated sessions', function (string $response, ?string $key, string $status, string $expected) {
    $server = stream_socket_server('tcp://127.0.0.1:0');
    $client = stream_socket_client('tcp://'.stream_socket_get_name($server, false));
    $peer = stream_socket_accept($server, 1);
    fclose($server);
    fwrite($peer, hex2bin($response));
    stream_socket_shutdown($peer, STREAM_SHUT_WR);
    stream_set_timeout($peer, 1);

    $terminal = new class($client) extends ZktecoConnection
    {
        public function __construct(private mixed $client) {}

        protected function openSocket(string $ip, int $port): mixed
        {
            return $this->client;
        }
    };

    try {
        $result = $terminal->test('127.0.0.1', 4370, $key);
        expect($result['status'])->toBe($status);
        expect(bin2hex(stream_get_contents($peer)))->toBe('5050827d08000000e80317fc00000000'.$expected);
    } finally {
        fclose($peer);
    }
})->with([
    'missing key' => ['5050827d08000000d507248f06690000', null, 'failure', ''],
    'accepted key' => ['5050827d08000000d507248f066900005050827d08000000d007288f06690100', '123456', 'success', '5050827d0c0000004e04518306690100267f32905050827d08000000e9030e9306690200'],
    'rejected key' => ['5050827d08000000d507248f066900005050827d08000000d507238f06690100', '123456', 'failure', '5050827d0c0000004e04518306690100267f3290'],
    'invalid checksum' => ['5050827d08000000d007000006690000', '123456', 'failure', ''],
    'truncated frame' => ['5050827d', null, 'failure', ''],
    'no key requested' => ['5050827d08000000d007298f06690000', null, 'success', '5050827d08000000e9030f9306690100'],
]);
