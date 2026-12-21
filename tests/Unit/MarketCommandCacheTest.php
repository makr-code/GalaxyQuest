<?php

declare(strict_types=1);

use PHPUnit\Framework\TestCase;

final class MarketCommandCacheTest extends TestCase
{
    public function testRetiredTradesAreRejectedAndOrdersInvalidateTradeCachesBeforeAcknowledging(): void
    {
        $source = file_get_contents(__DIR__ . '/../../api/market.php');
        self::assertIsString($source);
        self::assertStringContainsString("'buy', 'sell'       => action_retired_trade()", $source);
        $retiredStart = strpos($source, 'function action_retired_trade(');
        self::assertNotFalse($retiredStart);
        $retiredEnd = strpos($source, "\n}", $retiredStart);
        self::assertNotFalse($retiredEnd);
        $retired = substr($source, $retiredStart, $retiredEnd - $retiredStart);
        self::assertStringContainsString("only_method('POST')", $retired);
        self::assertStringContainsString('verify_csrf()', $retired);
        self::assertStringContainsString('json_error(', $retired);
        self::assertStringContainsString(', 409)', $retired);

        foreach ([
            'economic_request' => ['request', 'respond'],
            'create_order' => ['order', 'create'],
            'cancel_order' => ['order', 'cancel'],
        ] as $action => [$result, $operation]) {
            $start = strpos($source, "function action_{$action}(");
            self::assertNotFalse($start);
            $end = strpos($source, "\n}", $start);
            self::assertNotFalse($end);
            $handler = substr($source, $start, $end - $start);
            self::assertStringContainsString("only_method('POST')", $handler);
            self::assertStringContainsString('verify_csrf()', $handler);
            $invalidation = "invalidate_market_trade_cache(\$uid, (int)\${$result}['colony_id']);";
            self::assertSame(1, substr_count($handler, $invalidation));
            $work = strpos($handler, "->{$operation}(");
            $cache = strpos($handler, $invalidation);
            self::assertNotFalse($work);
            self::assertNotFalse($cache);
            self::assertLessThan($cache, $work);
            self::assertStringContainsString($invalidation . "\n    json_ok(['{$result}' => \${$result}]);", $handler);
        }
        self::assertStringContainsString("gq_cache_delete('game_overview', ['uid' => \$uid])", $source);
        self::assertStringContainsString("gq_cache_delete('game_resources', ['uid' => \$uid, 'cid' => \$colonyId])", $source);
    }

    public function testPriceAndHistoryReadsDoNotTrade(): void
    {
        $source = file_get_contents(__DIR__ . '/../../api/market.php');
        self::assertIsString($source);
        foreach (['get_prices', 'get_history'] as $action) {
            $start = strpos($source, "function action_{$action}(");
            self::assertNotFalse($start);
            $end = strpos($source, "\n}", $start);
            self::assertNotFalse($end);
            $handler = substr($source, $start, $end + 2 - $start);
            self::assertStringContainsString("only_method('GET')", $handler);
            self::assertStringNotContainsString('->exchange(', $handler);
            self::assertStringNotContainsString('ResourceLedger', $handler);
        }
    }
}
