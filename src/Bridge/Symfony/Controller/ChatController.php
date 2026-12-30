<?php

declare(strict_types=1);

namespace Odiseo\AiConversationalAgentBundle\Bridge\Symfony\Controller;

use Odiseo\AiConversationalAgentBundle\Agent\TurnRunner;
use Odiseo\AiConversationalAgentBundle\Bridge\Symfony\EventListener\MemoryExtractionListener;
use Odiseo\AiConversationalAgentBundle\Bridge\Symfony\Session\SessionResolver;
use Odiseo\AiConversationalAgentBundle\Provider\AuthenticationException;
use Odiseo\AiConversationalAgentBundle\Streaming\SseEncoder;
use Odiseo\AiConversationalAgentBundle\Support\Scalar;
use Psr\Log\LoggerInterface;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\RateLimiter\RateLimiterFactoryInterface;

/**
 * One turn as Server-Sent Events. The record is mutated while the turn runs and written on
 * kernel.terminate, which fires once the stream has ended; the turn's memory is extracted
 * from there too.
 */
final class ChatController
{
    public function __construct(
        private readonly SessionResolver $sessions,
        private readonly TurnRunner $turns,
        private readonly LoggerInterface $logger,
        private readonly RateLimiterFactoryInterface $perIp,
        private readonly RateLimiterFactoryInterface $perSession,
        private readonly MemoryExtractionListener $memory,
        private readonly int $maxMessageChars = 4000,
    ) {
    }

    public function chat(Request $request): Response
    {
        $record = $this->sessions->resolve($request);
        if (!$this->perIp->create($request->getClientIp() ?? 'unknown')->consume()->isAccepted()
            || !$this->perSession->create($record->sessionId)->consume()->isAccepted()) {
            return ApiError::json('too_many_messages', 429);
        }

        $body = $request->toArray();
        $message = trim(Scalar::string($body['message'] ?? null));
        if ('' === $message) {
            return ApiError::json('empty_message', 400);
        }
        if (mb_strlen($message) > $this->maxMessageChars) {
            return ApiError::json('message_too_long', 413);
        }

        $retry = true === ($body['retry'] ?? false);
        $surface = Scalar::keyed($body['page'] ?? null);
        $session = $this->sessions->context($record, $surface);

        // Before the stream: the session is written when the response starts.
        $this->turns->prepare($session);

        $response = new StreamedResponse(function () use ($record, $session, $message, $retry): void {
            // An open output buffer (the SAPI's output_buffering) holds the events until the
            // turn ends; it is closed before the first one. On the CLI the buffers belong to the
            // caller (a test client capturing the stream).
            while (\PHP_SAPI !== 'cli' && ob_get_level() > 0) {
                ob_end_flush();
            }
            // A person who closes the tab stops the turn here, between events, instead of PHP
            // aborting it mid-write: the loop then charges the round that was cut.
            ignore_user_abort(true);

            try {
                foreach ($this->turns->run($record, $session, $message, $retry) as $event) {
                    $this->write(SseEncoder::encode($event));
                    if (connection_aborted()) {
                        $this->logger->info('the person left; the turn stops');

                        return;
                    }
                }
                $this->memory->defer($this->turns->memoryOf($record, $session));
            } catch (AuthenticationException $failed) {
                $this->logger->error('the model credential was rejected', ['exception' => $failed]);
                $this->write(SseEncoder::encode(ApiError::event('not_configured')));
            } catch (\Throwable $failed) {
                $this->logger->error('the agent turn failed', ['exception' => $failed]);
                $this->write(SseEncoder::encode(ApiError::event('turn_failed')));
            }
        });
        $response->headers->set('Content-Type', 'text/event-stream');
        $response->headers->set('Cache-Control', 'no-cache');
        $response->headers->set('X-Accel-Buffering', 'no');

        return $response;
    }

    private function write(string $frame): void
    {
        echo $frame;
        flush();
    }
}
