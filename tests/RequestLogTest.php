<?php

namespace AlwaysOpen\RequestLogger\Tests;

use AlwaysOpen\RequestLogger\Models\RequestLogBaseModel;
use GuzzleHttp\Psr7\Request;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Orchestra\Testbench\TestCase as Orchestra;
use PHPUnit\Framework\Attributes\DataProvider;

class RequestLogTest extends Orchestra
{
    protected function setUp(): void
    {
        parent::setUp();

        Schema::create('request_logs', function (Blueprint $table): void {
            $table->id();
            $table->json('body')->nullable();
            $table->json('response')->nullable();
            $table->timestamp('occurred_at', 6);
            $table->timestamps(6);
        });
    }

    public function test_make_works(): void
    {
        $log = RequestLogBaseModel::make([
            'params' => 'test=true&log=everything',
            'body' => [],
            'http_method' => 'GET',
            'path' => '/test',
            'response' => [],
            'response_code' => 200,
        ]);

        $this->assertEquals(
            'test=true&log=everything',
            $log->params,
        );

        $this->assertEquals(
            200,
            $log->response_code,
        );

        $this->assertEquals(
            [],
            $log->response,
        );

        $this->assertNotNull($log->occurred_at);
    }

    public function test_make_from_guzzle_works(): void
    {
        $request = new Request(
            'POST',
            '/v1/test?test=true&log=everything',
            [],
            "['hidden' => 'value',]",
        );

        $log = RequestLogBaseModel::makeFromGuzzle($request);

        $this->assertSame('test=true&log=everything', $log->params);
        $this->assertSame('/v1/test', $log->path);
        $this->assertSame('POST', $log->http_method);
        $this->assertSame("['hidden' => 'value',]", $log->body);
        $this->assertNull($log->response_code);
    }

    /** @dataProvider payloads */
    #[DataProvider('payloads')]
    public function test_save_preserves_v2_1_payloads(
        array|string|null $input,
        ?string $storedJson,
        array|string|null $decoded
    ): void {
        $log = PersistedRequestLog::make(['body' => $input, 'response' => $input]);
        $log->save();

        $row = DB::table('request_logs')->find($log->getKey());
        $this->assertSame($storedJson, $row->body);
        $this->assertSame($storedJson, $row->response);

        $reloaded = $log->fresh();
        $this->assertSame($decoded, $reloaded->body);
        $this->assertSame($decoded, $reloaded->response);
    }

    public static function payloads(): array
    {
        $data = ['key' => ['value']];
        $json = '{"key":["value"]}';

        return [
            'JSON' => [$json, $json, $data],
            'doubly encoded JSON' => [json_encode($json, JSON_THROW_ON_ERROR), $json, $data],
            'array' => [$data, $json, $data],
            'plain string' => ['plain text', '"plain text"', 'plain text'],
            'empty string' => ['', '""', ''],
            'null' => [null, null, null],
        ];
    }

    public function test_occurred_at_keeps_microseconds_after_save(): void
    {
        $timestamp = '2026-12-15 10:23:45.123456';
        $log = PersistedRequestLog::make(['occurred_at' => Carbon::parse($timestamp)]);
        $log->save();

        $row = DB::table('request_logs')->find($log->getKey());
        $this->assertSame($timestamp, $row->occurred_at);
        $this->assertSame($timestamp, $log->fresh()->occurred_at->format('Y-m-d H:i:s.u'));
    }
}

class PersistedRequestLog extends RequestLogBaseModel
{
    protected $table = 'request_logs';
}
