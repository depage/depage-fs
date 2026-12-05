<?php

namespace Depage\Fs\Tests;

/**
 * Base class for the tests that need the remote test server.
 *
 * The server is not available on every machine, so the tests that use it skip
 * themselves when it cannot be reached. In CI the skip is turned into a
 * failure, because there the server is set up by the workflow.
 *
 * Tests/OperationsTestCase has the same guard for its subclasses, but the
 * tests that extend PHPUnit's TestCase directly need this base class.
 */
abstract class RemoteTestCase extends \PHPUnit\Framework\TestCase
{
    // {{{ setUp()
    /**
     * @brief setUp
     *
     * skips the whole class when the server is unreachable, so that a missing
     * service does not turn into a hundred and fifty errors
     *
     * @return void
     **/
    protected function setUp(): void
    {
        if (!depage_fs_server_available()) {
            if (depage_fs_server_required()) {
                // in CI the server is set up by the workflow, so a run without
                // one means the setup step did not happen: fail, do not skip
                $this->fail(
                    "the remote test server is not reachable, but this run "
                    . "requires one. REMOTE_HOST=" . ($GLOBALS['REMOTE_HOST'] ?? '')
                    . "\n\nStart it locally with:\n\n    make -C Tests/docker test"
                );
            }

            $this->markTestSkipped('no remote test server available');
        }

        parent::setUp();
    }
    // }}}
}

/* vim:set ft=php sw=4 sts=4 fdm=marker et : */
