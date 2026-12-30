<?php

declare(strict_types=1);

namespace Odiseo\AiConversationalAgentBundle\Tests\Unit\Bridge;

use Odiseo\AiConversationalAgentBundle\Bridge\Symfony\Controller\ChatController;
use Odiseo\AiConversationalAgentBundle\Bridge\Symfony\EventListener\MemoryExtractionListener;
use Odiseo\AiConversationalAgentBundle\Bridge\Symfony\OdiseoAiConversationalAgentBundle;
use Odiseo\AiConversationalAgentBundle\Bridge\Symfony\Session\SessionResolver;
use Odiseo\AiConversationalAgentBundle\Host\PrincipalResolverInterface;
use Odiseo\AiConversationalAgentBundle\Provider\Fake\FakeProvider;
use Odiseo\AiConversationalAgentBundle\Tests\Fixture\AgentBuilder;
use PHPUnit\Framework\TestCase;
use Psr\Log\NullLogger;
use Symfony\Component\DependencyInjection\ContainerBuilder;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Symfony\Component\RateLimiter\RateLimiterFactory;
use Symfony\Component\RateLimiter\Storage\InMemoryStorage;

final class ChatControllerTest extends TestCase
{
    public function testAMessageOverTheLimitIsRefusedBeforeTheTurn(): void
    {
        $response = $this->chat(str_repeat('a', 11), 10);

        self::assertSame(413, $response->getStatusCode());
        self::assertJsonStringEqualsJsonString('{"code": "message_too_long", "message": "The message is too long."}', (string) $response->getContent());
    }

    public function testTheLimitCountsCharactersOfTheTrimmedMessage(): void
    {
        $response = $this->chat('  '.str_repeat('ñ', 10).'  ', 10);

        self::assertInstanceOf(StreamedResponse::class, $response);
        self::assertSame(200, $response->getStatusCode());
    }

    public function testTheLimitComesFromTheConfiguration(): void
    {
        self::assertSame(4000, $this->configuredLimit([]));
        self::assertSame(500, $this->configuredLimit(['limits' => ['max_message_chars' => 500]]));
    }

    private function chat(string $message, int $limit): Response
    {
        $builder = new AgentBuilder(new FakeProvider([FakeProvider::text('Hi.')]));
        $turns = $builder->turnRunner();
        $sessions = new SessionResolver($builder->sessionStore, new class implements PrincipalResolverInterface {
            public function principalId(): string
            {
                return 'visitor-1';
            }

            public function isGuest(): bool
            {
                return true;
            }
        });
        $limiter = new RateLimiterFactory(['id' => 'test', 'policy' => 'no_limit'], new InMemoryStorage());
        $controller = new ChatController($sessions, $turns, new NullLogger(), $limiter, $limiter, new MemoryExtractionListener($turns, new NullLogger()), $limit);

        $request = Request::create('/chat', 'POST', content: json_encode(['message' => $message], \JSON_THROW_ON_ERROR));
        $request->headers->set(SessionResolver::HEADER, $sessions->start()->sessionId);

        return $controller->chat($request);
    }

    /** @param array<string, mixed> $config */
    private function configuredLimit(array $config): mixed
    {
        $container = new ContainerBuilder();
        $container->setParameter('kernel.environment', 'test');
        $container->setParameter('kernel.build_dir', sys_get_temp_dir());
        $extension = (new OdiseoAiConversationalAgentBundle())->getContainerExtension();
        self::assertNotNull($extension);
        $extension->load([['orm' => ['enabled' => false]] + $config], $container);

        $arguments = $container->getDefinition('odiseo_ai_conversational_agent.controller.chat')->getArguments();

        return $container->getParameterBag()->resolveValue(end($arguments));
    }
}
