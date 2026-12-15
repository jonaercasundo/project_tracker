<?php

use App\Services\ZktecoAttendanceReader;

it('reads G1 buffered attendance and preserves zero-padded employee IDs', function () {
    $reader = new ZktecoAttendanceReader;
    $data = pack('Vva24CVCx8', 40, 1, '00123', 1, 86401, 0);
    $frames = [
        [1503, pack('CvVV', 1, 13, 0, 0), 2000, pack('CV', 1, 44)],
        [1504, pack('VV', 0, 44), 1500, pack('V', 44)],
        [null, '', 1501, $data],
        [null, '', 2000, ''],
        [1502, '', 2000, ''],
    ];
    $download = $reader->download(function (?int $command = null, string $payload = '') use (&$frames): array {
        [$expected, $body, $code, $data] = array_shift($frames);
        expect([$command, $payload])->toBe([$expected, $body]);

        return compact('code', 'data');
    });

    expect($frames)->toBeEmpty();
    expect(iterator_to_array($reader->records($download)))->toBe([
        ['employee_id' => '00123', 'punched_at' => '2000-01-02 00:00:01', 'punch_code' => 0],
    ]);
});

it('refuses partial or malformed attendance data', function (string $buffer) {
    iterator_count((new ZktecoAttendanceReader)->records($buffer));
})->with([pack('V', 40), pack('V', 8).str_repeat('x', 8), pack('V', 40).str_repeat("\0", 40)])->throws(DomainException::class);
