<?php

namespace App\Services;

use DomainException;
use Generator;

class ZktecoAttendanceReader
{
    private const ATTENDANCE = 13;

    private const PREPARE_BUFFER = 1503;

    private const READ_BUFFER = 1504;

    private const FREE_BUFFER = 1502;

    private const PREPARE_DATA = 1500;

    private const DATA = 1501;

    private const OK = 2000;

    /** @param callable(?int=,string=):array{code:int,data:string} $read */
    public function download(callable $read): string
    {
        $reply = $read(self::PREPARE_BUFFER, pack('CvVV', 1, self::ATTENDANCE, 0, 0));
        if ($reply['code'] === self::DATA) {
            return $reply['data'];
        }
        if ($reply['code'] !== self::OK || strlen($reply['data']) < 5) {
            throw new DomainException('G1 attendance buffer unavailable (code '.$reply['code'].').');
        }

        $size = unpack('V', $reply['data'], 1)[1];
        if ($size < 4 || $size > 8000004) {
            throw new DomainException('Unexpected attendance buffer size.');
        }
        $buffer = '';
        $deadline = microtime(true) + 480;
        while (strlen($buffer) < $size) {
            if (microtime(true) > $deadline) {
                throw new DomainException('The attendance download timed out.');
            }
            $length = min(65472, $size - strlen($buffer));
            $reply = $read(self::READ_BUFFER, pack('VV', strlen($buffer), $length));
            $multipart = $reply['code'] === self::PREPARE_DATA;
            if ($multipart) {
                $reply = $read();
            }
            if ($reply['code'] !== self::DATA || strlen($reply['data']) !== $length) {
                throw new DomainException('Incomplete attendance block (code '.$reply['code'].', bytes '.strlen($reply['data']).').');
            }
            $buffer .= $reply['data'];
            if ($multipart && $read()['code'] !== self::OK) {
                throw new DomainException('Missing G1 block confirmation.');
            }
        }
        $read(self::FREE_BUFFER);

        return $buffer;
    }

    /** @return Generator<int, array{employee_id:string,punched_at:string,punch_code:int}> */
    public function records(#[\SensitiveParameter] string $buffer): Generator
    {
        $length = strlen($buffer);
        if ($length < 4 || unpack('V', $buffer)[1] !== $length - 4 || ($length - 4) % 40 !== 0) {
            throw new DomainException('Unsupported or incomplete G1 attendance data.');
        }
        for ($offset = 4; $offset < $length; $offset += 40) {
            $record = unpack('vuid/Z24employee/Cmethod/Vtime/Cpunch', $buffer, $offset);
            $employee = trim($record['employee']);
            $seconds = $record['time'];
            $days = intdiv($seconds, 86400);
            $day = $days % 31 + 1;
            $month = intdiv($days, 31) % 12 + 1;
            $year = 2000 + intdiv($days, 372);
            if (! checkdate($month, $day, $year) || ! preg_match('/^[[:graph:]]{1,24}$/D', $employee)) {
                throw new DomainException('Invalid G1 attendance record at row '.(intdiv($offset - 4, 40) + 1).'.');
            }
            yield [
                'employee_id' => $employee,
                'punched_at' => sprintf('%04d-%02d-%02d ', $year, $month, $day).gmdate('H:i:s', $seconds % 86400),
                'punch_code' => $record['punch'],
            ];
        }
    }
}
