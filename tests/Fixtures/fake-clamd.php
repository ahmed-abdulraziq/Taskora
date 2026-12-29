<?php

/*
 * A stand-in for clamd in tests. It answers INSTREAM scans on a free port
 * and finds a "virus" in any file that contains TASKORA-TEST-VIRUS. It
 * prints the port, then serves until it's stopped.
 */

$server = stream_socket_server('tcp://127.0.0.1:0', $code, $message);

if ($server === false) {
    fwrite(STDERR, $message);

    exit(1);
}

echo parse_url('tcp://'.stream_socket_get_name($server, false), PHP_URL_PORT).PHP_EOL;

while ($client = @stream_socket_accept($server, 60)) {
    $data = '';

    if (readBytes($client, 10) === "zINSTREAM\0") {
        while (strlen($header = readBytes($client, 4)) === 4 && ($length = unpack('N', $header)[1]) > 0) {
            $data .= readBytes($client, $length);
        }
    }

    fwrite($client, str_contains($data, 'TASKORA-TEST-VIRUS') ? "stream: Taskora.Test.Virus FOUND\0" : "stream: OK\0");
    fclose($client);
}

function readBytes($stream, int $length): string
{
    $data = '';

    while (strlen($data) < $length && ! feof($stream)) {
        $chunk = fread($stream, $length - strlen($data));

        if ($chunk === false || $chunk === '') {
            break;
        }

        $data .= $chunk;
    }

    return $data;
}
