<?php

require_once(__DIR__ . '/../vendor/autoload.php');
require_once(__DIR__ . '/RemoteTestCase.php');

/**
 * Whether the remote test server is reachable.
 *
 * The ftp and ssh tests talk to a mock server (sshd + vsftpd) that is started
 * by Tests/docker/docker-compose.yml locally, or by Tests/ci/setup-services.sh
 * on a CI runner. Without it those tests cannot run, so they skip themselves
 * instead of failing on a missing service.
 */
function depage_fs_server_available(): bool
{
    static $available = null;

    if ($available !== null) {
        return $available;
    }

    $host = $GLOBALS['REMOTE_HOST'] ?? '';

    if ($host === '') {
        return $available = false;
    }

    // port 22 is what the ssh tests use; the ftp tests run against the same
    // server, so a reachable sshd means the server container is up
    $connection = @fsockopen($host, 22, $errorNumber, $errorString, 1.0);

    if ($connection === false) {
        return $available = false;
    }

    fclose($connection);

    return $available = true;
}

/**
 * Whether a missing remote server should fail the run instead of skipping it.
 *
 * The CI workflow sets DEPAGE_REQUIRE_SERVER=1, because there the server is
 * part of the job setup and a run without one means the setup step did not
 * happen.
 */
function depage_fs_server_required(): bool
{
    return (string) (getenv('DEPAGE_REQUIRE_SERVER') ?: '') === '1';
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
