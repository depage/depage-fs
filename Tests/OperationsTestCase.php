<?php

namespace Depage\Fs\Tests;

use PHPUnit\Framework\TestCase;
use Depage\Fs\Exceptions\FsException;

abstract class OperationsTestCase extends TestCase
{
    // {{{ variables
    protected $root;
    protected $src = null;
    protected $dst = null;
    protected $fs = null;
    // }}}

    // {{{ setUp
    protected function setUp(): void
    {
        // the subclasses that talk to the remote server need it for every
        // test, so an unreachable one skips the whole class instead of
        // failing each test on its own
        if (!depage_fs_server_available() && $this->requiresServer()) {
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

        $this->root = __DIR__;
        $this->src = $this->createSrc();
        $this->dst = $this->createDst();

        $this->assertTrue($this->src->setUp());
        $this->assertTrue($this->dst->setUp());
        $this->assertTrue(chdir($this->src->getRoot()));

        $this->fs = $this->createTestObject();
    }
    // }}}
    // {{{ requiresServer
    /**
     * @brief requiresServer
     *
     * whether the tests of this class talk to the remote server. The local
     * only subclasses return false here and run everywhere.
     *
     * @return bool
     **/
    protected function requiresServer(): bool
    {
        return true;
    }
    // }}}
    // {{{ tearDown
    protected function tearDown(): void
    {
        // setUp() skips when the server is unreachable, so the helpers were
        // never created and there is nothing to tear down
        if ($this->src === null || $this->dst === null) {
            return;
        }

        $this->assertTrue($this->src->tearDown());
        $this->assertTrue($this->dst->tearDown());

        $this->assertTrue(chdir($this->root));
    }
    // }}}

    // {{{ createSrc
    protected function createSrc()
    {
        return new HelperFsLocal($this->tempRoot());
    }
    // }}}
    // {{{ tempRoot
    // the local test sandbox is churned (rm -rf + mkdir) between every test;
    // on container bind mounts (e.g. Docker Desktop on macOS) directory
    // unlinks propagate lazily, which makes the tests flaky - point
    // TEST_TMP_DIR at container-local storage to avoid that
    protected function tempRoot()
    {
        $base = !empty($GLOBALS['TEST_TMP_DIR']) ? $GLOBALS['TEST_TMP_DIR'] : $this->root;

        return $base . '/Temp';
    }
    // }}}

    // {{{ mkdirSrc
    protected function mkdirSrc($path)
    {
        $this->assertTrue($this->src->mkdir($path));
        $this->assertTrue($this->src->is_dir($path));
    }
    // }}}
    // {{{ mkdirDst
    protected function mkdirDst($path)
    {
        $this->assertTrue($this->dst->mkdir($path));
        $this->assertTrue($this->dst->is_dir($path));
    }
    // }}}
    // {{{ touchSrc
    protected function touchSrc($path, $mode = 0777)
    {
        $this->assertTrue($this->src->touch($path, $mode));
    }
    // }}}
    // {{{ touchDst
    protected function touchDst($path, $mode = 0777)
    {
        $this->assertTrue($this->dst->touch($path, $mode));
    }
    // }}}
    // {{{ createFileSrc
    protected function createFileSrc($path = 'testFile', $contents = 'testString')
    {
        $this->assertTrue($this->src->createFile($path, $contents));
    }
    // }}}
    // {{{ createFileDst
    protected function createFileDst($path = 'testFile', $contents = 'testString')
    {
        $this->assertTrue($this->dst->createFile($path, $contents));
    }
    // }}}

    // {{{ testLs
    public function testLs()
    {
        $this->mkdirDst('testDir');
        $this->mkdirDst('testAnotherDir');
        $this->touchDst('testFile');
        $this->touchDst('testAnotherFile');

        $lsReturn = $this->fs->ls('*');
        $expected = array(
            'testAnotherDir',
            'testAnotherFile',
            'testDir',
            'testFile',
        );

        $this->assertEquals($expected, $lsReturn);
    }
    // }}}
    // {{{ testLsDir
    public function testLsDir()
    {
        $this->mkdirDst('testDir');
        $this->mkdirDst('testAnotherDir');
        $this->touchDst('testFile');
        $this->touchDst('testAnotherFile');

        $lsDirReturn = $this->fs->lsDir('*');
        $expected = array(
            'testAnotherDir',
            'testDir',
        );

        $this->assertEquals($expected, $lsDirReturn);
    }
    // }}}
    // {{{ testLsFiles
    public function testLsFiles()
    {
        $this->mkdirDst('testDir');
        $this->mkdirDst('testAnotherDir');
        $this->touchDst('testFile');
        $this->touchDst('testAnotherFile');

        $lsFilesReturn = $this->fs->lsFiles('*');
        $expected = array(
            'testAnotherFile',
            'testFile',
        );

        $this->assertEquals($expected, $lsFilesReturn);
    }
    // }}}
    // {{{ testLsHidden
    public function testLsHidden()
    {
        $this->mkdirDst('testDir');
        $this->mkdirDst('.testHiddenDir');
        $this->touchDst('testFile');
        $this->touchDst('.testHiddenFile');

        $lsReturn = $this->fs->ls('*');
        $expected = array(
            'testDir',
            'testFile',
        );

        $this->assertEquals($expected, $lsReturn);

        $params = array('hidden' => true);
        $hiddenFs = $this->createTestObject($params);
        $lsReturn = $hiddenFs->ls('*');

        $expected = array(
            '.testHiddenDir',
            '.testHiddenFile',
            'testDir',
            'testFile',
        );

        $this->assertEquals($expected, $lsReturn);
    }
    // }}}
    // {{{ testLsRecursive
    public function testLsRecursive()
    {
        $this->mkdirDst('testDir/abc/abc/abc');
        $this->mkdirDst('testDir/abc/abcd/abcd');
        $this->mkdirDst('testDir/abc/abcde/abcde');
        $this->mkdirDst('testDir/abcd/abcde/abcde');
        $this->touchDst('testDir/abcFile');
        $this->touchDst('testDir/abc/abcFile');
        $this->touchDst('testDir/abc/abcd/abcFile');
        $this->touchDst('testDir/abcd/abcde/abcde/abcFile');

        $globReturn = $this->fs->ls('testDir');
        $this->assertEquals(array('testDir'), $globReturn);

        $globReturn = $this->fs->ls('*');
        $this->assertEquals(array('testDir'), $globReturn);

        $globReturn = $this->fs->ls('testDir/ab*');
        $expected = array(
            'testDir/abc',
            'testDir/abcd',
            'testDir/abcFile',
        );
        $this->assertEquals($expected, $globReturn);

        $globReturn = $this->fs->ls('testDir/ab*d/*');
        $expected = array(
            'testDir/abcd/abcde',
        );
        $this->assertEquals($expected, $globReturn);

        $globReturn = $this->fs->ls('testDir/ab?');
        $expected = array(
            'testDir/abc',
        );
        $this->assertEquals($expected, $globReturn);

        $globReturn = $this->fs->ls('*/*/*/*');
        $expected = array(
            'testDir/abc/abc/abc',
            'testDir/abc/abcd/abcd',
            'testDir/abc/abcd/abcFile',
            'testDir/abc/abcde/abcde',
            'testDir/abcd/abcde/abcde',
        );
        $this->assertEquals($expected, $globReturn);
    }
    // }}}
    // {{{ testCd
    public function testCd()
    {
        $pwd = $this->fs->pwd();
        $this->mkdirDst('testDir');
        $this->fs->cd('testDir');
        $newPwd = $this->fs->pwd();

        $this->assertEquals($pwd . 'testDir/', $newPwd);
    }
    // }}}
    // {{{ testCdOutOfBaseDir
    public function testCdOutOfBaseDir()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("Cannot leave base directory");

        $basePwd = $this->fs->pwd();
        $pwd = preg_replace(';Temp/$;', '', $basePwd);
        $this->assertEquals($pwd . 'Temp/', $basePwd);

        $this->fs->cd($pwd);
    }
    // }}}
    // {{{ testCdOutOfBaseDirRelative
    public function testCdOutOfBaseDirRelative()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("Cannot leave base directory");

        $this->fs->cd('..');
    }
    // }}}
    // {{{ testCdFail
    public function testCdFail()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("Directory not accessible");

        $this->fs->cd('dirDoesntExist');
    }
    // }}}
    // {{{ testMkdir
    public function testMkdir()
    {
        $this->assertFalse($this->dst->is_dir('testDir'));
        $this->fs->mkdir('testDir', 0777, false);
        $this->assertTrue($this->dst->is_dir('testDir'));
    }
    // }}}
    // {{{ testMkdirDefault
    public function testMkdirDefault()
    {
        $this->assertFalse($this->dst->is_dir('testDir'));
        $this->fs->mkdir('testDir');
        $this->assertTrue($this->dst->is_dir('testDir'));
    }
    // }}}
    // {{{ testMkdirRecursive
    public function testMkdirRecursive()
    {
        $this->assertFalse($this->dst->is_dir('testDir'));
        $this->assertFalse($this->dst->is_dir('testDir/testSubDir'));

        $this->fs->mkdir('testDir/testSubDir');

        $this->assertTrue($this->dst->is_dir('testDir/testSubDir'));
    }
    // }}}
    // {{{ testMkdirRecursiveExists
    public function testMkdirRecursiveExists()
    {
        $this->mkdirDst('testDir');
        $this->assertFalse($this->dst->is_dir('testDir/testSubDir'));

        $this->fs->mkdir('testDir/testSubDir');

        $this->assertTrue($this->dst->is_dir('testDir/testSubDir'));
    }
    // }}}
    // {{{ testMkdirFail
    public function testMkdirFail()
    {
        $this->expectException(FsException::class);

        $this->assertFalse($this->dst->is_dir('testDir'));
        $this->assertFalse($this->dst->is_dir('testDir/testSubDir'));

        $this->fs->mkdir('testDir/testSubDir', 0777, false);
    }
    // }}}
    // {{{ testRm
    public function testRm()
    {
        $this->createFileDst('testFile');

        $this->fs->rm('testFile');

        $this->assertFalse($this->dst->is_file('/testFile'));
    }
    // }}}
    // {{{ testRmDir
    public function testRmDir()
    {
        $this->mkdirDst('testDir');

        $this->fs->rm('testDir');

        $this->assertFalse($this->dst->is_dir('testDir'));
    }
    // }}}
    // {{{ testRmRecursive
    public function testRmRecursive()
    {
        $this->mkdirDst('testDir/testSubDir');
        $this->createFileDst('testDir/testFile');
        $this->createFileDst('testDir/testSubDir/testFile');

        $this->fs->rm('testDir');

        $this->assertFalse($this->dst->is_dir('testDir'));
        $this->assertFalse($this->dst->is_file('/testDir'));
    }
    // }}}
    // {{{ testRmDoesntExist
    public function testRmDoesntExist()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("doesn't exist.");

        $this->fs->rm('filedoesntexist');
    }
    // }}}
    // {{{ testRmCurrent
    public function testRmCurrent()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("Cannot delete current or parent directory");

        $this->mkdirDst('testDir');

        $this->fs->cd('testDir');
        $this->fs->rm('../testDir');
    }
    // }}}
    // {{{ testRmParentDirOfCurrent
    public function testRmParentDirOfCurrent()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("Cannot delete current or parent directory");

        $this->mkdirDst('testDir/testSubDir');

        $pwd = $this->fs->pwd();
        $this->fs->cd('testDir/testSubDir');
        $this->fs->rm($pwd . '/testDir');
    }
    // }}}

    // {{{ testCopy
    public function testCopy()
    {
        $this->createFileDst('testFile');
        $this->assertFalse($this->dst->is_file('testFile2'));

        $this->fs->copy('testFile', 'testFile2');
        $this->assertTrue($this->dst->is_file('testFile'));
        $this->assertTrue($this->dst->checkFile('testFile2'));
    }
    // }}}
    // {{{ testCopyOverwrite
    public function testCopyOverwrite()
    {
        $this->createFileDst('testFile', 'before');
        $this->createFileDst('testFile2', 'after');

        $this->fs->copy('testFile2', 'testFile');
        $this->assertTrue($this->dst->checkFile('testFile', 'after'));
    }
    // }}}
    // {{{ testCopyIntoDirectory
    public function testCopyIntoDirectory()
    {
        $this->createFileDst('testFile');
        $this->mkdirDst('testDir');

        $this->fs->copy('testFile', 'testDir');
        $this->assertTrue($this->dst->is_file('testFile'));
        $this->assertTrue($this->dst->checkFile('testDir/testFile'));
    }
    // }}}
    // {{{ testCopySourceDoesntExist
    public function testCopySourceDoesntExist()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("source doesn't exist");

        $this->mkdirDst('testDir');
        $this->assertFalse($this->dst->is_file('/testFile'));

        $this->fs->copy('testFile', 'testDir/testFile');
    }
    // }}}

    // {{{ testMv
    public function testMv()
    {
        $this->createFileDst('testFile');
        $this->assertFalse($this->dst->is_file('testFile2'));

        $this->fs->mv('testFile', 'testFile2');
        $this->assertFalse($this->dst->is_file('testFile'));
        $this->assertTrue($this->dst->checkFile('testFile2'));
    }
    // }}}
    // {{{ testMvOverwrite
    public function testMvOverwrite()
    {
        $this->createFileDst('testFile', 'before');
        $this->createFileDst('testFile2', 'after');

        $this->fs->mv('testFile2', 'testFile');
        $this->assertTrue($this->dst->checkFile('testFile', 'after'));
    }
    // }}}
    // {{{ testMvIntoDirectory
    public function testMvIntoDirectory()
    {
        $this->createFileDst('testFile');
        $this->mkdirDst('testDir');

        $this->fs->mv('testFile', 'testDir');
        $this->assertTrue($this->dst->checkFile('testDir/testFile'));
    }
    // }}}
    // {{{ testMvSourceDoesntExist
    public function testMvSourceDoesntExist()
    {
        $this->expectException(FsException::class);
        $this->expectExceptionMessage("source doesn't exist");

        $this->mkdirDst('testDir');
        $this->assertFalse($this->dst->is_file('/testFile'));

        $this->fs->mv('testFile', 'testDir/testFile');
    }
    // }}}

    // {{{ testGet
    public function testGet()
    {
        $this->createFileDst('testFile');

        $this->fs->get('testFile');
        $this->assertTrue($this->src->checkFile('testFile'));
    }
    // }}}
    // {{{ testGetNamed
    public function testGetNamed()
    {
        $this->createFileDst('testFile');

        $this->fs->get('testFile', 'testFile2');
        $this->assertTrue($this->src->checkFile('testFile2'));
    }
    // }}}
    // {{{ testGetOverwrite
    public function testGetOverwrite()
    {
        $this->createFileDst('testFile', 'after');
        $this->createFileSrc('testFile2', 'before');

        $this->fs->get('testFile', 'testFile2');
        $this->assertTrue($this->src->checkFile('testFile2', 'after'));
    }
    // }}}
    // {{{ testPut
    public function testPut()
    {
        $this->createFileSrc('testFile');

        $this->assertFalse($this->dst->is_file('/testFile2'));
        $this->fs->put('testFile', 'testFile2');
        $this->assertTrue($this->src->checkFile('testFile'));
        $this->assertTrue($this->dst->checkFile('testFile2'));
    }
    // }}}
    // {{{ testPutBinary
    public function testPutBinary()
    {
        $this->assertFalse($this->dst->is_file('/bash'));
        $this->assertTrue(is_file('/bin/bash'));
        $this->fs->put('/bin/bash', 'bash');

        $this->assertSame(sha1_file('/bin/bash'), $this->dst->sha1_file('bash'), 'Failed asserting that two files are equal.');
    }
    // }}}
    // {{{ testPutOverwrite
    public function testPutOverwrite()
    {
        $this->createFileDst('testFile', 'before');
        $this->createFileSrc('testFile2', 'after');

        $this->fs->put('testFile2', 'testFile');
        $this->assertTrue($this->dst->checkFile('testFile', 'after'));
    }
    // }}}

    // {{{ testExistsFile
    public function testExistsFile()
    {
        $this->createFileDst('testFile');

        $this->assertTrue($this->fs->exists('testFile'));
        $this->assertFalse($this->fs->exists('i_dont_exist'));
    }
    // }}}
    // {{{ testExistsDir
    public function testExistsDir()
    {
        $this->mkdirDst('testDir');

        $this->assertTrue($this->fs->exists('testDir'));
        $this->assertFalse($this->fs->exists('i_dont_exist'));
    }
    // }}}
    // {{{ testFileInfo
    public function testFileInfo()
    {
        $this->createFileDst('testFile');
        $fileInfo = $this->fs->fileInfo('testFile');

        $this->assertTrue(is_a($fileInfo, 'SplFileInfo'));
        $this->assertTrue($fileInfo->isFile());
    }
    // }}}

    // {{{ testGetString
    public function testGetString()
    {
        $this->createFileDst('testFile');

        $this->assertEquals('testString', $this->fs->getString('testFile'));
    }
    // }}}
    // {{{ testPutString
    public function testPutString()
    {
        $this->fs->putString('testFile', 'testString');

        $this->assertTrue($this->dst->checkFile('testFile'));
    }
    // }}}
    // {{{ testPutStringOverwrite
    public function testPutStringOverwrite()
    {
        $this->createFileDst('testFile', 'before');
        $this->fs->putString('testFile', 'after');

        $this->assertTrue($this->dst->checkFile('testFile', 'after'));
    }
    // }}}

    // {{{ testTest
    public function testTest()
    {
        $this->assertTrue($this->fs->test());
        $this->assertTrue($this->dst->tearDown());
        $this->assertFalse($this->fs->test($error));
        $this->assertStringContainsString('file_put_contents', $error);
    }
    // }}}

    // {{{ testLateConnectInvalidDirectory
    public function testLateConnectInvalidDirectory()
    {
        $params = array('path' => 'directorydoesnotexist');
        $this->createTestObject($params);
    }
    // }}}
    // {{{ testLateConnectInvalidDirectoryFail
    public function testLateConnectInvalidDirectoryFail()
    {
        $this->expectException(FsException::class);

        $params = array('path' => 'directorydoesnotexist');
        $fs = $this->createTestObject($params);
        $fs->ls('*');
    }
    // }}}

    // {{{ testEmptyParamsPath
    public function testEmptyParamsPath()
    {
        $params = array();
        $fs = $this->createTestObject($params);
        $fs->ls('*');

        $params = array('path' => '');
        $fs = $this->createTestObject($params);
        $fs->ls('*');

        $params = array('path' => '.');
        $fs = $this->createTestObject($params);
        $fs->ls('*');

        $params = array('path' => './');
        $fs = $this->createTestObject($params);
        $fs->ls('*');
    }
    // }}}
}

// vim:set ft=php sw=4 sts=4 fdm=marker et :
