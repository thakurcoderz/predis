<?php

/*
 * This file is part of the Predis package.
 *
 * (c) 2009-2020 Daniele Alessandri
 * (c) 2021-2026 Till Krüss
 *
 * For the full copyright and license information, please view the LICENSE
 * file that was distributed with this source code.
 */

namespace Predis\Cluster;

use PHPUnit\Framework\MockObject\MockObject;
use PredisTestCase;

class RedisStrategyTest extends PredisTestCase
{
    /**
     * @group disconnected
     */
    public function testSupportsKeyTags(): void
    {
        $strategy = $this->getClusterStrategy();

        $this->assertSame(12182, $strategy->getSlotByKey('{foo}'));
        $this->assertSame(12182, $strategy->getSlotByKey('{foo}:bar'));
        $this->assertSame(12182, $strategy->getSlotByKey('{foo}:baz'));
        $this->assertSame(12182, $strategy->getSlotByKey('bar:{foo}:baz'));
        $this->assertSame(12182, $strategy->getSlotByKey('bar:{foo}:{baz}'));

        $this->assertSame(12182, $strategy->getSlotByKey('bar:{foo}:baz{}'));
        $this->assertSame(9415, $strategy->getSlotByKey('{}bar:{foo}:baz'));

        $this->assertSame(0, $strategy->getSlotByKey(''));
        $this->assertSame(15257, $strategy->getSlotByKey('{}'));
    }

    /**
     * @group disconnected
     */
    public function testSupportedCommands(): void
    {
        /** @var RedisStrategy */
        $strategy = $this->getClusterStrategy();

        $this->assertSame($this->getExpectedCommands(), $strategy->getSupportedCommands());
    }

    /**
     * @group disconnected
     */
    public function testReturnsNullOnUnsupportedCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $command = $this->getCommandFactory()->create('ping');

        $this->assertNull($strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testFirstKeyCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key'];

        foreach ($this->getExpectedCommands('keys-first') as $commandID) {
            if ($commandID === 'ARLASTITEMS') {
                $arguments[] = 10;
            }

            if ($commandID === 'ARSCAN') {
                $arguments[] = 11;
            }

            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testAllKeysCommandsWithOneKey(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key'];

        foreach ($this->getExpectedCommands('keys-all') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testAllKeysCommandsWithMoreKeys(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key1', 'key2'];

        foreach ($this->getExpectedCommands('keys-all') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testInterleavedKeysCommandsWithOneKey(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key:1', 'value1'];

        foreach ($this->getExpectedCommands('keys-interleaved') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testInterleavedKeysCommandsWithMoreKeys(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key:1', 'value1', 'key:2', 'value2'];

        foreach ($this->getExpectedCommands('keys-interleaved') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testFakeKeyCommandsWithOneKey(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['1', '2'];

        foreach ($this->getExpectedCommands('keys-fake') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForSortCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['{key}:1', 'value1', '{key}:2', 'value2'];

        $commandID = 'SORT';

        $command = $commands->create($commandID, ['{key}:1']);
        $this->assertNotNull($strategy->getSlot($command), $commandID);

        $command = $commands->create($commandID, ['{key}:1', ['STORE' => '{key}:2']]);
        $this->assertNotNull($strategy->getSlot($command), $commandID);
    }

    /**
     * @group disconnected
     */
    public function testKeysForBlockingListCommandsWithOneKey(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key:1', 10];

        foreach ($this->getExpectedCommands('keys-blockinglist') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForBlockingListCommandsWithMoreKeys(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key:1', 'key:2', 10];

        foreach ($this->getExpectedCommands('keys-blockinglist') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForStreamCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        // These commands drop or reshape their arguments unless all of them are given.
        $arguments = [
            'XACKDEL' => ['key', 'group', 'KEEPREF', ['1-1']],
            'XCLAIM' => ['key', 'group', 'consumer', 0, ['1-1']],
            'XDELEX' => ['key', 'KEEPREF', ['1-1']],
            'XNACK' => ['key', 'group', 'silent', ['1-1']],
            'XPENDING' => ['key', 'group'],
        ];

        foreach ($this->getExpectedCommands('keys-stream') as $commandID) {
            $command = $commands->create($commandID, $arguments[$commandID]);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForStreamSubcommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        // The key of these commands follows the subcommand.
        $arguments = [
            'XGROUP' => ['CREATE', 'key', 'group', '$'],
            'XINFO' => ['GROUPS', 'key'],
            'BLESS' => ['GET', 'key'],
        ];

        foreach ($this->getExpectedCommands('keys-stream-subcommand') as $commandID) {
            $command = $commands->create($commandID, $arguments[$commandID]);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testReturnsNullOnStreamSubcommandsWithoutKey(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        foreach ($this->getExpectedCommands('keys-stream-subcommand') as $commandID) {
            $command = $commands->create($commandID, ['HELP']);
            $this->assertNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForStreamReadCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        // The keys follow the STREAMS token and are trailed by the same number of IDs.
        $arguments = [
            'XREAD' => [null, null, ['{key}:1', '{key}:2'], '0', '0'],
            'XREADGROUP' => ['group', 'consumer', null, null, false, '{key}:1', '{key}:2', '0', '0'],
        ];

        foreach ($this->getExpectedCommands('keys-stream-read') as $commandID) {
            $command = $commands->create($commandID, $arguments[$commandID]);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    public function testKeysForFirstTwoKeysCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['{key}:source', '{key}:destination', 'LEFT', 'RIGHT'];

        foreach ($this->getExpectedCommands('keys-first-two') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForStreamReadCommandsWithReservedNames(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        // A group or a consumer may be named after the token that separates the keys.
        $command = $commands->create('XREADGROUP', ['streams', 'streams', null, null, false, 'key', '0']);
        $this->assertSame($strategy->getSlotByKey('key'), $strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testReturnsNullOnStreamReadCommandsWithDifferentSlots(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $arguments = [
            'XREAD' => [null, null, ['key:1', 'key:2'], '0', '0'],
            'XREADGROUP' => ['group', 'consumer', null, null, false, 'key:1', 'key:2', '0', '0'],
        ];

        foreach ($this->getExpectedCommands('keys-stream-read') as $commandID) {
            $command = $commands->create($commandID, $arguments[$commandID]);
            $this->assertNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testReturnsNullOnFirstTwoKeysCommandsWithDifferentSlots(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['key:source', 'key:destination', 'LEFT', 'RIGHT'];

        foreach ($this->getExpectedCommands('keys-first-two') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForVectorSetCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $arguments = [
            'VADD' => ['key', [1.0, 2.0], 'element'],
            'VSIM' => ['key', [1.0, 2.0]],
        ];

        foreach ($this->getExpectedCommands('keys-vector') as $commandID) {
            $command = $commands->create($commandID, $arguments[$commandID]);
            $this->assertSame($strategy->getSlotByKey('key'), $strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForModuleCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $arguments = [
            'JSON.ARRAPPEND' => ['key', '$', '1'],
            'JSON.ARRINDEX' => ['key', '$', '1'],
            'JSON.ARRINSERT' => ['key', '$', 0, '1'],
            'JSON.ARRLEN' => ['key'],
            'JSON.ARRPOP' => ['key'],
            'JSON.ARRTRIM' => ['key', '$', 0, 1],
            'JSON.CLEAR' => ['key'],
            'JSON.DEBUG' => ['MEMORY', 'key'],
            'JSON.DEL' => ['key'],
            'JSON.FORGET' => ['key'],
            'JSON.GET' => ['key'],
            'JSON.MERGE' => ['key', '$', '{}'],
            'JSON.MGET' => [['{key}:1', '{key}:2'], '$'],
            'JSON.MSET' => ['{key}:1', '$', '1', '{key}:2', '$', '2'],
            'JSON.NUMINCRBY' => ['key', '$', 1],
            'JSON.OBJKEYS' => ['key'],
            'JSON.OBJLEN' => ['key'],
            'JSON.RESP' => ['key'],
            'JSON.SET' => ['key', '$', '{}'],
            'JSON.STRAPPEND' => ['key', '$', '"a"'],
            'JSON.STRLEN' => ['key'],
            'JSON.TOGGLE' => ['key', '$'],
            'JSON.TYPE' => ['key'],
            'BF.ADD' => ['key', 'item'],
            'BF.EXISTS' => ['key', 'item'],
            'BF.INFO' => ['key'],
            'BF.INSERT' => ['key', -1, -1, -1, false, false, 'item'],
            'BF.LOADCHUNK' => ['key', 1, 'data'],
            'BF.MADD' => ['key', 'item'],
            'BF.MEXISTS' => ['key', 'item'],
            'BF.RESERVE' => ['key', 0.01, 100],
            'BF.SCANDUMP' => ['key', 0],
            'CF.ADD' => ['key', 'item'],
            'CF.ADDNX' => ['key', 'item'],
            'CF.COUNT' => ['key', 'item'],
            'CF.DEL' => ['key', 'item'],
            'CF.EXISTS' => ['key', 'item'],
            'CF.INFO' => ['key'],
            'CF.INSERT' => ['key', -1, false, 'item'],
            'CF.INSERTNX' => ['key', -1, false, 'item'],
            'CF.LOADCHUNK' => ['key', 1, 'data'],
            'CF.MEXISTS' => ['key', 'item'],
            'CF.RESERVE' => ['key', 100],
            'CF.SCANDUMP' => ['key', 0],
            'CMS.INCRBY' => ['key', 'item', 1],
            'CMS.INFO' => ['key'],
            'CMS.INITBYDIM' => ['key', 10, 5],
            'CMS.INITBYPROB' => ['key', 0.01, 0.01],
            'CMS.MERGE' => ['{key}:dst', ['{key}:1', '{key}:2']],
            'CMS.QUERY' => ['key', 'item'],
            'TDIGEST.ADD' => ['key', 1.0],
            'TDIGEST.BYRANK' => ['key', 1],
            'TDIGEST.BYREVRANK' => ['key', 1],
            'TDIGEST.CDF' => ['key', 1],
            'TDIGEST.CREATE' => ['key'],
            'TDIGEST.INFO' => ['key'],
            'TDIGEST.MAX' => ['key'],
            'TDIGEST.MERGE' => ['{key}:dst', ['{key}:1', '{key}:2']],
            'TDIGEST.MIN' => ['key'],
            'TDIGEST.QUANTILE' => ['key', 0.5],
            'TDIGEST.RANK' => ['key', 1.0],
            'TDIGEST.RESET' => ['key'],
            'TDIGEST.REVRANK' => ['key', 1.0],
            'TDIGEST.TRIMMED_MEAN' => ['key', 0.1, 0.9],
            'TOPK.ADD' => ['key', 'item'],
            'TOPK.INCRBY' => ['key', 'item', 1],
            'TOPK.INFO' => ['key'],
            'TOPK.LIST' => ['key'],
            'TOPK.QUERY' => ['key', 'item'],
            'TOPK.RESERVE' => ['key', 10],
            'TS.ADD' => ['key', 1, 1.0],
            'TS.ALTER' => ['key'],
            'TS.CREATE' => ['key'],
            'TS.CREATERULE' => ['{key}:src', '{key}:dst', 'avg', 10],
            'TS.DECRBY' => ['key', 1.0],
            'TS.DEL' => ['key', 0, 1],
            'TS.DELETERULE' => ['{key}:src', '{key}:dst'],
            'TS.GET' => ['key'],
            'TS.INCRBY' => ['key', 1.0],
            'TS.INFO' => ['key'],
            'TS.MADD' => ['{key}:1', 1, 1.0, '{key}:2', 1, 2.0],
            'TS.RANGE' => ['key', 0, 1],
            'TS.READ' => ['key', 0],
            'TS.REVRANGE' => ['key', 0, 1],
        ];

        foreach ($this->getExpectedCommands('keys-module') as $commandID) {
            $command = $commands->create(str_replace('.', '', $commandID), $arguments[$commandID]);
            $this->assertSame($strategy->getSlotByKey('key'), $strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForModuleCommandsAcrossSlots(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $arguments = [
            'JSONMGET' => [['{key}:1', '{other}:2'], '$'],
            'JSONMSET' => ['{key}:1', '$', '1', '{other}:2', '$', '2'],
            'CMSMERGE' => ['{key}:dst', ['{key}:1', '{other}:2']],
            'TDIGESTMERGE' => ['{key}:dst', ['{other}:1']],
            'TSCREATERULE' => ['{key}:src', '{other}:dst', 'avg', 10],
            'TSDELETERULE' => ['{key}:src', '{other}:dst'],
            'TSMADD' => ['{key}:1', 1, 1.0, '{other}:2', 1, 2.0],
        ];

        foreach ($arguments as $commandID => $commandArguments) {
            $command = $commands->create($commandID, $commandArguments);
            $this->assertNull($strategy->getSlot($command), $commandID);
        }

        // JSON.DEBUG HELP has no key.
        $command = $commands->create('JSONDEBUG', ['HELP']);
        $this->assertNull($strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testKeysForHimportCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        // HIMPORT SET is routed by the hash slot of its key (at position 1).
        $command = $commands->create('HIMPORT', ['SET', '{key}:1', 'fieldset', 'v1', 'v2']);
        $this->assertNotNull($strategy->getSlot($command));

        // PREPARE/DISCARD/DISCARDALL have no key and are not slot-routable.
        $command = $commands->create('HIMPORT', ['PREPARE', 'fieldset', 'f1', 'f2']);
        $this->assertNull($strategy->getSlot($command));

        $command = $commands->create('HIMPORT', ['DISCARD', 'fieldset']);
        $this->assertNull($strategy->getSlot($command));

        $command = $commands->create('HIMPORT', ['DISCARDALL']);
        $this->assertNull($strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testKeysForHashFieldCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $arguments = [
            'HEXPIRE' => ['key', 60, ['field']],
            'HEXPIREAT' => ['key', 1893456000, ['field']],
            'HPERSIST' => ['key', ['field']],
            'HPEXPIRE' => ['key', 60000, ['field']],
            'HPEXPIREAT' => ['key', 1893456000000, ['field']],
            'HTTL' => ['key', ['field']],
            'HPTTL' => ['key', ['field']],
            'HEXPIRETIME' => ['key', ['field']],
            'HPEXPIRETIME' => ['key', ['field']],
            'HGETEX' => ['key', ['field']],
            'HGETDEL' => ['key', ['field']],
        ];

        foreach ($this->getExpectedCommands('keys-hash-field') as $commandID) {
            $command = $commands->create($commandID, $arguments[$commandID]);
            $this->assertSame($strategy->getSlotByKey('key'), $strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForSetMemberCommands(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $arguments = [
            'SADDEX' => ['key', ['member']],
            'SEXPIRE' => ['key', 60, ['member']],
            'SEXPIREAT' => ['key', 1893456000, ['member']],
            'SPEXPIRE' => ['key', 60000, ['member']],
            'SPEXPIREAT' => ['key', 1893456000000, ['member']],
            'STTL' => ['key', ['member']],
            'SPTTL' => ['key', ['member']],
            'SEXPIRETIME' => ['key', ['member']],
            'SPEXPIRETIME' => ['key', ['member']],
            'SPERSIST' => ['key', ['member']],
        ];

        foreach ($this->getExpectedCommands('keys-set-member') as $commandID) {
            $command = $commands->create($commandID, $arguments[$commandID]);
            $this->assertSame($strategy->getSlotByKey('key'), $strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForObjectSubcommand(): void
    {
        $strategy = $this->getClusterStrategy();

        $command = $this->getCommandFactory()->create('OBJECT', ['ENCODING', 'key']);

        $this->assertSame($strategy->getSlotByKey('key'), $strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testReturnsNullOnObjectSubcommandWithoutKey(): void
    {
        $strategy = $this->getClusterStrategy();
        $command = $this->getCommandFactory()->create('OBJECT', ['HELP']);

        $this->assertNull($strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testKeysForGeoradiusCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $commandID = 'GEORADIUS';

        $command = $commands->create($commandID, ['{key}:1', 10, 10, 1, 'km']);
        $this->assertNotNull($strategy->getSlot($command), $commandID);

        $command = $commands->create($commandID, ['{key}:1', 10, 10, 1, 'km', 'store', '{key}:2', 'storedist', '{key}:3']);
        $this->assertNotNull($strategy->getSlot($command), $commandID);
    }

    /**
     * @group disconnected
     */
    public function testKeysForGeoradiusByMemberCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();

        $commandID = 'GEORADIUSBYMEMBER';

        $command = $commands->create($commandID, ['{key}:1', 'member', 1, 'km']);
        $this->assertNotNull($strategy->getSlot($command), $commandID);

        $command = $commands->create($commandID, ['{key}:1', 'member', 1, 'km', 'store', '{key}:2', 'storedist', '{key}:3']);
        $this->assertNotNull($strategy->getSlot($command), $commandID);
    }

    /**
     * @group disconnected
     */
    public function testKeysForEvalCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['%SCRIPT%', 1, 'key:1', 'value1'];

        foreach ($this->getExpectedCommands('keys-script') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForSUnsubscribeCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = [];

        foreach ($this->getExpectedCommands('keys-sunsubscribe') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForEvalReadOnlyCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $commands = $this->getCommandFactory();
        $arguments = ['%SCRIPT%', ['key:1'], 'value1'];

        foreach ($this->getExpectedCommands('keys-script-ro') as $commandID) {
            $command = $commands->create($commandID, $arguments);
            $this->assertNotNull($strategy->getSlot($command), $commandID);
        }
    }

    /**
     * @group disconnected
     */
    public function testKeysForScriptCommand(): void
    {
        $strategy = $this->getClusterStrategy();
        $arguments = ['key:1', 'value1'];

        /** @var \Predis\Command\CommandInterface|MockObject */
        $command = $this->getMockBuilder('Predis\Command\ScriptCommand')
            ->onlyMethods(['getScript', 'getKeysCount'])
            ->getMock();
        $command
            ->expects($this->once())
            ->method('getScript')
            ->willReturn('return true');
        $command
            ->expects($this->exactly(2))
            ->method('getKeysCount')
            ->willReturn(1);
        $command->setArguments($arguments);

        $this->assertNotNull($strategy->getSlot($command), "Script Command [{$command->getId()}]");
    }

    /**
     * @group disconnected
     */
    public function testUnsettingCommandHandler(): void
    {
        /** @var RedisStrategy */
        $strategy = $this->getClusterStrategy();
        $strategy->setCommandHandler('set');
        $strategy->setCommandHandler('get', null);

        $commands = $this->getCommandFactory();
        $command = $commands->create('set', ['key', 'value']);
        $this->assertNull($strategy->getSlot($command));

        $command = $commands->create('get', ['key']);
        $this->assertNull($strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testSettingCustomCommandHandler(): void
    {
        $callable = $this->getMockBuilder('stdClass')
            ->addMethods(['__invoke'])
            ->getMock();
        $callable
            ->expects($this->once())
            ->method('__invoke')
            ->with($this->isInstanceOf('Predis\Command\CommandInterface'))
            ->willReturn('key');

        /** @var RedisStrategy */
        $strategy = $this->getClusterStrategy();
        $strategy->setCommandHandler('get', $callable);

        $commands = $this->getCommandFactory();
        $command = $commands->create('get', ['key']);

        $this->assertNotNull($strategy->getSlot($command));
    }

    /**
     * @group disconnected
     */
    public function testThrowsExceptionOnGetDistributorMethod(): void
    {
        $this->expectException('Predis\NotSupportedException');
        $this->expectExceptionMessage('Predis\Cluster\RedisStrategy does not provide an external distributor');

        $strategy = $this->getClusterStrategy();
        $strategy->getDistributor();
    }

    // ******************************************************************** //
    // ---- HELPER METHODS ------------------------------------------------ //
    // ******************************************************************** //

    /**
     * Creates the default cluster strategy object.
     *
     * @return StrategyInterface
     */
    protected function getClusterStrategy(): StrategyInterface
    {
        $strategy = new RedisStrategy();

        return $strategy;
    }

    /**
     * Returns the list of expected supported commands.
     *
     * @param ?string $type Optional type of command (based on its keys)
     *
     * @return array
     */
    protected function getExpectedCommands(?string $type = null): array
    {
        $commands = [
            /* commands operating on the key space */
            'EXISTS' => 'keys-all',
            'DEL' => 'keys-all',
            'UNLINK' => 'keys-all',
            'TYPE' => 'keys-first',
            'EXPIRE' => 'keys-first',
            'EXPIREAT' => 'keys-first',
            'PERSIST' => 'keys-first',
            'PEXPIRE' => 'keys-first',
            'PEXPIREAT' => 'keys-first',
            'TTL' => 'keys-first',
            'PTTL' => 'keys-first',
            'SORT' => 'keys-first', // TODO
            'DUMP' => 'keys-first',
            'RESTORE' => 'keys-first',
            'OBJECT' => 'keys-object-subcommand',
            'FLUSHDB' => 'keys-fake',

            /* commands operating on string values */
            'APPEND' => 'keys-first',
            'DECR' => 'keys-first',
            'DECRBY' => 'keys-first',
            'GET' => 'keys-first',
            'GETBIT' => 'keys-first',
            'MGET' => 'keys-all',
            'SET' => 'keys-first',
            'GETRANGE' => 'keys-first',
            'GETSET' => 'keys-first',
            'INCR' => 'keys-first',
            'INCRBY' => 'keys-first',
            'INCRBYFLOAT' => 'keys-first',
            'INCREX' => 'keys-first',
            'SETBIT' => 'keys-first',
            'SETEX' => 'keys-first',
            'MSET' => 'keys-interleaved',
            'MSETNX' => 'keys-interleaved',
            'SETNX' => 'keys-first',
            'SETRANGE' => 'keys-first',
            'STRLEN' => 'keys-first',
            'SUBSTR' => 'keys-first',
            'BITOP' => 'keys-bitop',
            'BITCOUNT' => 'keys-first',
            'BITFIELD' => 'keys-first',
            'BITRANGEINTARRAY' => 'keys-first',

            /* commands operating on lists */
            'LINSERT' => 'keys-first',
            'LINDEX' => 'keys-first',
            'LLEN' => 'keys-first',
            'LMOVEM' => 'keys-first-two',
            'LPOP' => 'keys-first',
            'RPOP' => 'keys-first',
            'RPOPLPUSH' => 'keys-all',
            'BLMOVEM' => 'keys-first-two',
            'BLPOP' => 'keys-blockinglist',
            'BRPOP' => 'keys-blockinglist',
            'BRPOPLPUSH' => 'keys-blockinglist',
            'LPUSH' => 'keys-first',
            'LPUSHX' => 'keys-first',
            'RPUSH' => 'keys-first',
            'RPUSHX' => 'keys-first',
            'LRANGE' => 'keys-first',
            'LREM' => 'keys-first',
            'LSET' => 'keys-first',
            'LTRIM' => 'keys-first',

            /* commands operating on arrays */
            'ARCOUNT' => 'keys-first',
            'ARDEL' => 'keys-first',
            'ARDELRANGE' => 'keys-first',
            'ARGET' => 'keys-first',
            'ARGETRANGE' => 'keys-first',
            'ARGREP' => 'keys-first',
            'ARINFO' => 'keys-first',
            'ARINSERT' => 'keys-first',
            'ARLASTITEMS' => 'keys-first',
            'ARLEN' => 'keys-first',
            'ARMGET' => 'keys-first',
            'ARMSET' => 'keys-first',
            'ARNEXT' => 'keys-first',
            'AROP' => 'keys-first',
            'ARRING' => 'keys-first',
            'ARSCAN' => 'keys-first',
            'ARSEEK' => 'keys-first',
            'ARSET' => 'keys-first',

            /* commands operating on sets */
            'SADD' => 'keys-first',
            'SCARD' => 'keys-first',
            'SDIFF' => 'keys-all',
            'SDIFFSTORE' => 'keys-all',
            'SINTER' => 'keys-all',
            'SINTERSTORE' => 'keys-all',
            'SUNION' => 'keys-all',
            'SUNIONSTORE' => 'keys-all',
            'SISMEMBER' => 'keys-first',
            'SMEMBERS' => 'keys-first',
            'SSCAN' => 'keys-first',
            'SPOP' => 'keys-first',
            'SRANDMEMBER' => 'keys-first',
            'SREM' => 'keys-first',
            'SADDEX' => 'keys-set-member',
            'SEXPIRE' => 'keys-set-member',
            'SEXPIREAT' => 'keys-set-member',
            'SPEXPIRE' => 'keys-set-member',
            'SPEXPIREAT' => 'keys-set-member',
            'STTL' => 'keys-set-member',
            'SPTTL' => 'keys-set-member',
            'SEXPIRETIME' => 'keys-set-member',
            'SPEXPIRETIME' => 'keys-set-member',
            'SPERSIST' => 'keys-set-member',

            /* commands operating on sorted sets */
            'ZADD' => 'keys-first',
            'ZCARD' => 'keys-first',
            'ZCOUNT' => 'keys-first',
            'ZINCRBY' => 'keys-first',
            'ZINTERSTORE' => 'keys-zaggregated',
            'ZRANGE' => 'keys-first',
            'ZRANGEBYSCORE' => 'keys-first',
            'ZRANK' => 'keys-first',
            'ZREM' => 'keys-first',
            'ZREMRANGEBYRANK' => 'keys-first',
            'ZREMRANGEBYSCORE' => 'keys-first',
            'ZREVRANGE' => 'keys-first',
            'ZREVRANGEBYSCORE' => 'keys-first',
            'ZREVRANK' => 'keys-first',
            'ZSCORE' => 'keys-first',
            'ZMSCORE' => 'keys-first',
            'ZMOVE' => 'keys-first-two',
            'BZMOVE' => 'keys-first-two',
            'ZMOVEMEMBER' => 'keys-first-two',
            'ZUNIONSTORE' => 'keys-zaggregated',
            'ZSCAN' => 'keys-first',
            'ZLEXCOUNT' => 'keys-first',
            'ZRANGEBYLEX' => 'keys-first',
            'ZREMRANGEBYLEX' => 'keys-first',
            'ZREVRANGEBYLEX' => 'keys-first',

            /* commands operating on hashes */
            'HDEL' => 'keys-first',
            'HEXISTS' => 'keys-first',
            'HGET' => 'keys-first',
            'HGETALL' => 'keys-first',
            'HMGET' => 'keys-first',
            'HMSET' => 'keys-first',
            'HINCRBY' => 'keys-first',
            'HINCRBYFLOAT' => 'keys-first',
            'HKEYS' => 'keys-first',
            'HLEN' => 'keys-first',
            'HSET' => 'keys-first',
            'HSETNX' => 'keys-first',
            'HVALS' => 'keys-first',
            'HSCAN' => 'keys-first',
            'HSTRLEN' => 'keys-first',
            'HIMPORT' => 'keys-himport',
            'HEXPIRE' => 'keys-hash-field',
            'HEXPIREAT' => 'keys-hash-field',
            'HPERSIST' => 'keys-hash-field',
            'HPEXPIRE' => 'keys-hash-field',
            'HPEXPIREAT' => 'keys-hash-field',
            'HTTL' => 'keys-hash-field',
            'HPTTL' => 'keys-hash-field',
            'HEXPIRETIME' => 'keys-hash-field',
            'HPEXPIRETIME' => 'keys-hash-field',
            'HGETEX' => 'keys-hash-field',
            'HGETDEL' => 'keys-hash-field',

            /* commands operating on streams */
            'XACK' => 'keys-first',
            'XACKDEL' => 'keys-stream',
            'XADD' => 'keys-first',
            'XAUTOCLAIM' => 'keys-first',
            'XCFGSET' => 'keys-first',
            'XCLAIM' => 'keys-stream',
            'XDEL' => 'keys-first',
            'XDELEX' => 'keys-stream',
            'XGROUP' => 'keys-stream-subcommand',
            'XINFO' => 'keys-stream-subcommand',
            'XLEN' => 'keys-first',
            'XNACK' => 'keys-stream',
            'XPENDING' => 'keys-stream',
            'XRANGE' => 'keys-first',
            'XREAD' => 'keys-stream-read',
            'XREADGROUP' => 'keys-stream-read',
            'XREVRANGE' => 'keys-first',
            'XSETID' => 'keys-first',
            'XTRIM' => 'keys-first',

            /* commands operating on blessings */
            'BLESS' => 'keys-stream-subcommand',

            /* commands operating on vector sets */
            'VADD' => 'keys-vector',
            'VCARD' => 'keys-first',
            'VDIM' => 'keys-first',
            'VEMB' => 'keys-first',
            'VGETATTR' => 'keys-first',
            'VINFO' => 'keys-first',
            'VLINKS' => 'keys-first',
            'VRANDMEMBER' => 'keys-first',
            'VRANGE' => 'keys-first',
            'VREM' => 'keys-first',
            'VSETATTR' => 'keys-first',
            'VSIM' => 'keys-vector',

            /* commands operating on JSON documents */
            'JSON.ARRAPPEND' => 'keys-module',
            'JSON.ARRINDEX' => 'keys-module',
            'JSON.ARRINSERT' => 'keys-module',
            'JSON.ARRLEN' => 'keys-module',
            'JSON.ARRPOP' => 'keys-module',
            'JSON.ARRTRIM' => 'keys-module',
            'JSON.CLEAR' => 'keys-module',
            'JSON.DEBUG' => 'keys-module',
            'JSON.DEL' => 'keys-module',
            'JSON.FORGET' => 'keys-module',
            'JSON.GET' => 'keys-module',
            'JSON.MERGE' => 'keys-module',
            'JSON.MGET' => 'keys-module',
            'JSON.MSET' => 'keys-module',
            'JSON.NUMINCRBY' => 'keys-module',
            'JSON.OBJKEYS' => 'keys-module',
            'JSON.OBJLEN' => 'keys-module',
            'JSON.RESP' => 'keys-module',
            'JSON.SET' => 'keys-module',
            'JSON.STRAPPEND' => 'keys-module',
            'JSON.STRLEN' => 'keys-module',
            'JSON.TOGGLE' => 'keys-module',
            'JSON.TYPE' => 'keys-module',

            /* commands operating on Bloom filters */
            'BF.ADD' => 'keys-module',
            'BF.EXISTS' => 'keys-module',
            'BF.INFO' => 'keys-module',
            'BF.INSERT' => 'keys-module',
            'BF.LOADCHUNK' => 'keys-module',
            'BF.MADD' => 'keys-module',
            'BF.MEXISTS' => 'keys-module',
            'BF.RESERVE' => 'keys-module',
            'BF.SCANDUMP' => 'keys-module',

            /* commands operating on Cuckoo filters */
            'CF.ADD' => 'keys-module',
            'CF.ADDNX' => 'keys-module',
            'CF.COUNT' => 'keys-module',
            'CF.DEL' => 'keys-module',
            'CF.EXISTS' => 'keys-module',
            'CF.INFO' => 'keys-module',
            'CF.INSERT' => 'keys-module',
            'CF.INSERTNX' => 'keys-module',
            'CF.LOADCHUNK' => 'keys-module',
            'CF.MEXISTS' => 'keys-module',
            'CF.RESERVE' => 'keys-module',
            'CF.SCANDUMP' => 'keys-module',

            /* commands operating on Count-Min sketches */
            'CMS.INCRBY' => 'keys-module',
            'CMS.INFO' => 'keys-module',
            'CMS.INITBYDIM' => 'keys-module',
            'CMS.INITBYPROB' => 'keys-module',
            'CMS.MERGE' => 'keys-module',
            'CMS.QUERY' => 'keys-module',

            /* commands operating on t-digest sketches */
            'TDIGEST.ADD' => 'keys-module',
            'TDIGEST.BYRANK' => 'keys-module',
            'TDIGEST.BYREVRANK' => 'keys-module',
            'TDIGEST.CDF' => 'keys-module',
            'TDIGEST.CREATE' => 'keys-module',
            'TDIGEST.INFO' => 'keys-module',
            'TDIGEST.MAX' => 'keys-module',
            'TDIGEST.MERGE' => 'keys-module',
            'TDIGEST.MIN' => 'keys-module',
            'TDIGEST.QUANTILE' => 'keys-module',
            'TDIGEST.RANK' => 'keys-module',
            'TDIGEST.RESET' => 'keys-module',
            'TDIGEST.REVRANK' => 'keys-module',
            'TDIGEST.TRIMMED_MEAN' => 'keys-module',

            /* commands operating on Top-K sketches */
            'TOPK.ADD' => 'keys-module',
            'TOPK.INCRBY' => 'keys-module',
            'TOPK.INFO' => 'keys-module',
            'TOPK.LIST' => 'keys-module',
            'TOPK.QUERY' => 'keys-module',
            'TOPK.RESERVE' => 'keys-module',

            /* commands operating on time series */
            'TS.ADD' => 'keys-module',
            'TS.ALTER' => 'keys-module',
            'TS.CREATE' => 'keys-module',
            'TS.CREATERULE' => 'keys-module',
            'TS.DECRBY' => 'keys-module',
            'TS.DEL' => 'keys-module',
            'TS.DELETERULE' => 'keys-module',
            'TS.GET' => 'keys-module',
            'TS.INCRBY' => 'keys-module',
            'TS.INFO' => 'keys-module',
            'TS.MADD' => 'keys-module',
            'TS.RANGE' => 'keys-module',
            'TS.READ' => 'keys-module',
            'TS.REVRANGE' => 'keys-module',

            /* commands operating on HyperLogLog */
            'PFADD' => 'keys-first',
            'PFCOUNT' => 'keys-all',
            'PFMERGE' => 'keys-all',

            /* scripting */
            'EVAL' => 'keys-script',
            'EVALSHA' => 'keys-script',
            'EVAL_RO' => 'keys-script-ro',
            'EVALSHA_RO' => 'keys-script-ro',

            /* server */
            'INFO' => 'keys-fake',

            /* commands performing geospatial operations */
            'GEOADD' => 'keys-first',
            'GEOHASH' => 'keys-first',
            'GEOPOS' => 'keys-first',
            'GEODIST' => 'keys-first',
            'GEORADIUS' => 'keys-georadius',
            'GEORADIUSBYMEMBER' => 'keys-georadius',

            /* sharded pubsub */
            'SSUBSCRIBE' => 'keys-all',
            'SUNSUBSCRIBE' => 'keys-sunsubscribe',
            'SPUBLISH' => 'keys-first',

            /* cluster */
            'CLUSTER' => 'keys-fake',

            /* control */
            'ACL' => 'keys-fake',
        ];

        if (isset($type)) {
            $commands = array_filter($commands, static function (string $expectedType) use ($type) {
                return $expectedType === $type;
            });
        }

        return array_keys($commands);
    }
}
