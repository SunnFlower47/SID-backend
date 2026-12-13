<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Tests\TestCase;

class AiControllerSecurityTest extends TestCase
{
    use RefreshDatabase;

    public function test_gemini_request_sends_api_key_in_header_not_query_string(): void
    {
        $dummyKey = 'AIzaSyDummyTestKeyNeverReal1234567890';
        config([
            'services.gemini.key' => $dummyKey,
            'services.gemini.model' => 'gemini-flash-lite-latest',
        ]);

        Http::fake([
            'https://generativelanguage.googleapis.com/*' => Http::response([
                'candidates' => [
                    [
                        'content' => [
                            'parts' => [
                                ['text' => 'Halo warga, ini jawaban uji.'],
                            ],
                        ],
                    ],
                ],
            ], 200),
        ]);

        $response = $this->withoutMiddleware()->postJson('/api/v1/chat', [
            'message' => 'Jam pelayanan kantor desa?',
        ]);

        $response->assertStatus(200)
            ->assertJson(['success' => true]);

        Http::assertSent(function (Request $request) use ($dummyKey) {
            return str_starts_with($request->url(), 'https://generativelanguage.googleapis.com/v1beta/models/')
                && ! str_contains($request->url(), '?')
                && ! str_contains($request->url(), 'key=')
                && ! str_contains($request->url(), $dummyKey)
                && $request->hasHeader('x-goog-api-key', $dummyKey);
        });
    }

    public function test_simulated_connection_exception_never_logs_api_key_or_parameterized_url(): void
    {
        $dummyKey = 'AIzaSyDummyLeakedSecret9876543210ABC';
        $leakedUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini:generateContent?key={$dummyKey}";

        config([
            'services.gemini.key' => $dummyKey,
            'services.gemini.model' => 'gemini-flash-lite-latest',
        ]);

        $capturedLogs = [];
        Log::listen(function (MessageLogged $event) use (&$capturedLogs) {
            $capturedLogs[] = $event->message.' '.json_encode($event->context);
        });

        Http::fake(function () use ($leakedUrl) {
            throw new ConnectionException("cURL error 28: Operation timed out for {$leakedUrl}");
        });

        $this->withoutMiddleware()->postJson('/api/v1/chat', [
            'message' => 'Syarat surat domisili?',
        ])->assertStatus(503);

        $this->assertNotEmpty($capturedLogs);
        foreach ($capturedLogs as $logLine) {
            $this->assertStringNotContainsString($dummyKey, $logLine);
            $this->assertStringNotContainsString('key=', $logLine);
            $this->assertStringNotContainsString($leakedUrl, $logLine);
        }
    }

    public function test_simulated_unexpected_exception_never_logs_api_key_or_parameterized_url(): void
    {
        $dummyKey = 'AIzaSyDummyLeakedSecret9876543210XYZ';
        $leakedUrl = "https://generativelanguage.googleapis.com/v1beta/models/gemini:generateContent?key={$dummyKey}";

        config([
            'services.gemini.key' => $dummyKey,
            'services.gemini.model' => 'gemini-flash-lite-latest',
        ]);

        $capturedLogs = [];
        Log::listen(function (MessageLogged $event) use (&$capturedLogs) {
            $capturedLogs[] = $event->message.' '.json_encode($event->context);
        });

        Http::fake(function () use ($leakedUrl) {
            throw new \RuntimeException("Unexpected upstream failure at {$leakedUrl}");
        });

        $this->withoutMiddleware()->postJson('/api/v1/chat', [
            'message' => 'Syarat surat usaha?',
        ])->assertStatus(500);

        $this->assertNotEmpty($capturedLogs);
        foreach ($capturedLogs as $logLine) {
            $this->assertStringNotContainsString($dummyKey, $logLine);
            $this->assertStringNotContainsString('key=', $logLine);
            $this->assertStringNotContainsString($leakedUrl, $logLine);
        }
    }
}
