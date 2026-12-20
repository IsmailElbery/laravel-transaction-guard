<?php

namespace Elbery\TransactionGuard\Tests;

use Elbery\TransactionGuard\Events\UnsafeHttpRequestDetected;
use Elbery\TransactionGuard\UnsafeHttpRequest;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Http;

final class DetectionEventTest extends TestCase
{
    /** @var list<UnsafeHttpRequestDetected> */
    private array $detected = [];

    protected function setUp(): void
    {
        parent::setUp();

        $this->detected = [];
        Event::listen(UnsafeHttpRequestDetected::class, function (UnsafeHttpRequestDetected $event) {
            $this->detected[] = $event;
        });
    }

    public function test_warn_mode_dispatches_the_event_once_with_details(): void
    {
        $this->mode('warn');

        DB::transaction(fn () => Http::post('https://sms.test/send?api_key=secret')); $line = __LINE__;

        self::assertCount(1, $this->detected);
        $event = $this->detected[0];
        self::assertSame('POST', $event->method);
        self::assertSame('sqlite', $event->connection);
        self::assertSame(1, $event->depth);
        self::assertSame('warn', $event->mode);
        self::assertSame($this->thisFile(), $event->file);
        self::assertSame($line, $event->line);
        self::assertSame($this->thisFile().':'.$line, $event->location());
        self::assertStringNotContainsString('secret', serialize($event));
        self::assertSame(1, $this->calls);
    }

    public function test_throw_mode_dispatches_the_event_before_throwing(): void
    {
        $this->mode('throw');

        $line = __LINE__ + 2;
        try {
            DB::transaction(fn () => Http::post('https://sms.test/send'));
            self::fail('Expected the guard to interrupt the request.');
        } catch (UnsafeHttpRequest $e) {
            self::assertSame($this->thisFile(), $e->callerFile);
            self::assertSame($line, $e->callerLine);
            self::assertSame($this->thisFile().':'.$line, $e->location());
            self::assertSame($this->detected[0]->location(), $e->location());
            self::assertStringContainsString(' at '.$this->thisFile().':'.$line.'.', $e->getMessage());
        }

        self::assertCount(1, $this->detected);
        self::assertSame('throw', $this->detected[0]->mode);
        self::assertSame(0, $this->calls);
    }

    public function test_no_event_in_off_mode_or_outside_a_transaction(): void
    {
        $this->mode('off');
        DB::transaction(fn () => Http::post('https://sms.test/send'));

        $this->mode('warn');
        Http::post('https://sms.test/send');

        self::assertSame([], $this->detected);
        self::assertSame(2, $this->calls);
    }

    public function test_location_points_at_the_application_line_not_a_helper_inside_it(): void
    {
        $this->mode('warn');

        DB::transaction(fn () => $this->sendSms());

        self::assertSame($this->sendSmsLine, $this->detected[0]->line);
    }

    public function test_a_listener_that_notifies_over_http_does_not_loop(): void
    {
        $this->mode('warn');
        Event::listen(UnsafeHttpRequestDetected::class, function () {
            // e.g. a Slack webhook or an SMS to the on-call developer,
            // sent while the transaction is still open.
            Http::post('https://hooks.test/notify');
        });

        DB::transaction(fn () => Http::post('https://sms.test/send'));

        self::assertCount(1, $this->detected);
        self::assertCount(1, $this->warnings());
        self::assertSame(2, $this->calls); // the SMS and the notification
    }

    public function test_the_guard_keeps_working_after_a_listener_throws(): void
    {
        $this->mode('warn');
        $explode = true;
        Event::listen(UnsafeHttpRequestDetected::class, function () use (&$explode) {
            if ($explode) {
                $explode = false;
                throw new \LogicException('listener failed');
            }
        });

        try {
            DB::transaction(fn () => Http::post('https://sms.test/send'));
        } catch (\LogicException) {
        }

        DB::transaction(fn () => Http::post('https://sms.test/send'));

        self::assertCount(2, $this->detected);
    }

    private int $sendSmsLine = 0;

    private function sendSms(): void
    {
        Http::post('https://sms.test/send'); $this->sendSmsLine = __LINE__;
    }

    private function thisFile(): string
    {
        return str_replace('\\', '/', __FILE__);
    }
}
