<?php

declare(strict_types=1);

namespace Magirc\Tests;

use Magirc\Stats\ChanStats;
use PDO;
use PHPUnit\Framework\TestCase;

/**
 * ChanStats against SQLite, laid out like Warden's chanstats tables.
 */
final class ChanStatsTest extends TestCase
{
    private PDO $pdo;

    protected function setUp(): void
    {
        $this->pdo = new PDO('sqlite::memory:');
        $hours = implode(', ', array_map(fn ($h) => "time$h INTEGER DEFAULT 0", range(0, 23)));
        $this->pdo->exec('CREATE TABLE "warden_chanstats" (id INTEGER PRIMARY KEY, chan TEXT NOT NULL DEFAULT \'\', '
            . 'nick TEXT NOT NULL DEFAULT \'\', type TEXT NOT NULL, letters INTEGER DEFAULT 0, words INTEGER DEFAULT 0, '
            . 'line INTEGER DEFAULT 0, actions INTEGER DEFAULT 0, smileys_happy INTEGER DEFAULT 0, smileys_sad INTEGER DEFAULT 0, '
            . "smileys_other INTEGER DEFAULT 0, kicks INTEGER DEFAULT 0, kicked INTEGER DEFAULT 0, modes INTEGER DEFAULT 0, topics INTEGER DEFAULT 0, $hours)");
        $ins = $this->pdo->prepare('INSERT INTO warden_chanstats (chan, nick, type, line, words, smileys_happy, smileys_sad, time13) VALUES (?, ?, ?, ?, ?, ?, ?, ?)');
        foreach (['total', 'daily'] as $type) {
            $ins->execute(['#a', '', $type, 30, 90, 2, 1, 30]);
            $ins->execute(['#b', '', $type, 10, 20, 0, 0, 10]);
            $ins->execute(['#a', 'Alice', $type, 20, 60, 2, 1, 20]);
            $ins->execute(['', 'Alice', $type, 25, 70, 2, 1, 25]);
            $ins->execute(['', 'Bob', $type, 5, 9, 0, 0, 5]);
        }
    }

    private function resets(array $types): void
    {
        $this->pdo->exec('CREATE TABLE "warden_chanstats_resets" (type TEXT PRIMARY KEY, period TEXT NOT NULL)');
        $ins = $this->pdo->prepare('INSERT INTO warden_chanstats_resets (type, period) VALUES (?, ?)');
        foreach ($types as $t) {
            $ins->execute([$t, 'x']);
        }
    }

    public function testQueriesOnSqlite(): void
    {
        $this->resets(['daily', 'weekly', 'monthly']);
        $stats = new ChanStats($this->pdo, 'warden_');

        self::assertSame('sqlite', $stats->driver());
        self::assertTrue($stats->tableExists());
        self::assertTrue($stats->channelHasStats('#a'));
        self::assertFalse($stats->channelHasStats('#none'));
        self::assertTrue($stats->userHasStats('Alice'));

        $top = $stats->topChannels('total', 10, ['#b']);
        self::assertSame(['#a'], array_column($top, 'channel'));
        self::assertSame(30, $top[0]['lines']);
        self::assertSame(3, $top[0]['smileys']);

        self::assertSame(['Alice', 'Bob'], array_column($stats->topUsers('total'), 'account'));
        self::assertSame(['Alice'], array_column($stats->channelUsers('#a', 'total'), 'account'));
        self::assertSame(['#a'], array_column($stats->userChannels('Alice', 'total'), 'channel'));
        self::assertSame(25, $stats->userTotals('Alice', 'total')['lines']);
        self::assertNull($stats->channelTotals('#none', 'total'));
        self::assertSame(30, $stats->hourly('#a', '', 'total')[13]);
    }

    public function testWardenResetsEnablePeriods(): void
    {
        $this->resets(['daily', 'weekly', 'monthly']);
        $stats = new ChanStats($this->pdo, 'warden_');

        self::assertSame('warden', $stats->status()['source']);
        self::assertSame(ChanStats::TYPES, $stats->periods());
        self::assertSame('daily', $stats->normalizeType('daily'));
    }

    public function testMissingResetTypeFallsBackToTotal(): void
    {
        $this->resets(['daily']);
        $stats = new ChanStats($this->pdo, 'warden_');

        self::assertFalse($stats->status()['periods']);
        self::assertStringContainsString('weekly', $stats->status()['reason']);
        self::assertSame(['total'], $stats->periods());
        self::assertSame('total', $stats->normalizeType('daily'));
    }

    public function testNoResetsTableOutsideMysql(): void
    {
        $stats = new ChanStats($this->pdo, 'warden_');

        self::assertSame('none', $stats->status()['source']);
        self::assertSame(['total'], $stats->periods());
    }
}
