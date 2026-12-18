<?php

declare(strict_types=1);

namespace Ggiraud\DatadogToolkit\Tests;

use Doctrine\DBAL\Result;
use Doctrine\ORM\AbstractQuery;
use Doctrine\ORM\Configuration;
use Doctrine\ORM\EntityManagerInterface;
use Doctrine\ORM\Internal\Hydration\AbstractHydrator;
use Doctrine\ORM\Query\ResultSetMapping;
use Ggiraud\DatadogToolkit\DatadogUserInterface;
use Ggiraud\DatadogToolkit\HttpNoiseSubscriber;
use Ggiraud\DatadogToolkit\SetDatadogUserSubscriber;
use PHPUnit\Framework\Attributes\RequiresPhpExtension;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\HttpFoundation\Response;
use Symfony\Component\HttpKernel\Event\RequestEvent;
use Symfony\Component\HttpKernel\Event\TerminateEvent;
use Symfony\Component\HttpKernel\HttpKernelInterface;
use Symfony\Component\Security\Core\Authentication\Token\Storage\TokenStorage;
use Symfony\Component\Security\Core\Authentication\Token\SwitchUserToken;
use Symfony\Component\Security\Core\Authentication\Token\UsernamePasswordToken;
use Symfony\Component\Security\Core\User\UserInterface;

use function Ggiraud\DatadogToolkit\setDatadogEntityRootContext;

#[RequiresPhpExtension('ddtrace')]
final class TracingTest extends TestCase
{
    private \DDTrace\SpanStack $stack;
    private \DDTrace\RootSpanData $root;

    protected function setUp(): void
    {
        $this->stack = \DDTrace\active_stack();
        $this->root = \DDTrace\start_trace_span();
    }

    protected function tearDown(): void
    {
        if ($this->root === \DDTrace\active_span()) {
            \DDTrace\close_span();
        }
        \DDTrace\switch_stack($this->stack);
    }

    public function testNestedItemDoesNotReplaceOuterResource(): void
    {
        $provider = new NestedProvider();
        $provider->provide(new \ApiPlatform\Metadata\Get(class: Item::class), ['id' => 7]);
        self::assertSame('7', $this->root->attributes['entity.id']);
    }

    public function testProcessorReturningAnHttpResponseKeepsThePersistedResource(): void
    {
        $operation = new \ApiPlatform\Metadata\Post(class: Item::class);
        $processor = new WriteProcessor(new WriteProcessor());
        $processor->process(new Item(18), $operation);
        self::assertSame('18', $this->root->attributes['entity.id']);
    }

    public function testOverrideOnlyRemovesPreviousEntityKeys(): void
    {
        $this->root->attributes['entity.class'] = 'Old';
        $this->root->attributes['entity.status'] = 'previous';
        $this->root->attributes['other.key'] = 'untouched';
        $entity = new class {
            public function getId(): int
            {
                return 7;
            }
        };
        setDatadogEntityRootContext($entity);
        self::assertSame('Old', $this->root->attributes['entity.class']);
        setDatadogEntityRootContext($entity, override: true);
        self::assertSame('7', $this->root->attributes['entity.id']);
        self::assertArrayNotHasKey('entity.status', $this->root->attributes);
        self::assertSame('untouched', $this->root->attributes['other.key']);
    }

    public function testOnlySuccessfulInfrastructureRequestsAreRejected(): void
    {
        $kernel = $this->createStub(HttpKernelInterface::class);
        $subscriber = new HttpNoiseSubscriber();
        \DDTrace\set_priority_sampling(1);
        $subscriber->onTerminate(new TerminateEvent($kernel, Request::create('/health'), new Response('', 503)));
        $subscriber->onTerminate(new TerminateEvent($kernel, Request::create('/download/file.css'), new Response()));
        self::assertSame(1, \DDTrace\get_priority_sampling());
        $subscriber->onTerminate(new TerminateEvent($kernel, Request::create('/health'), new Response()));
        self::assertSame(-1, \DDTrace\get_priority_sampling());
    }

    public function testMainRequestIdentityIsScopedToTheTrace(): void
    {
        $storage = new TokenStorage();
        $admin = new UsernamePasswordToken(new TraceUser('admin'), 'main');
        $storage->setToken(new SwitchUserToken(new TraceUser('target'), 'main', [], $admin));
        $subscriber = new SetDatadogUserSubscriber($storage);
        $kernel = $this->createStub(HttpKernelInterface::class);
        $subscriber->onKernelRequest(new RequestEvent($kernel, new Request(), HttpKernelInterface::SUB_REQUEST));
        self::assertArrayNotHasKey('usr.id', $this->root->attributes);
        $request = new RequestEvent($kernel, new Request(), HttpKernelInterface::MAIN_REQUEST);
        $subscriber->onKernelRequest($request);
        self::assertSame('target', $this->root->attributes['usr.id']);
        self::assertSame('admin', $this->root->attributes['usr.impersonator']);
        $stack = \DDTrace\active_stack();
        $next = \DDTrace\start_trace_span();
        try {
            $storage->setToken(null);
            $subscriber->onKernelRequest($request);
            self::assertArrayNotHasKey('usr.id', $next->attributes);
            $storage->setToken($admin);
            $subscriber->onKernelRequest($request);
            self::assertSame('admin', $next->attributes['usr.id']);
            self::assertArrayNotHasKey('usr.impersonator', $next->attributes);
        } finally {
            \DDTrace\close_span();
            \DDTrace\switch_stack($stack);
        }
    }

    public function testTotalItemsSpanIsKeptOnTheFirstCallOnly(): void
    {
        $paginator = new FakePaginator(1234);
        $totals = [$paginator->getTotalItems(), $paginator->getTotalItems(), (new FakePaginator(3))->getTotalItems()];
        self::assertSame([1234.0, 1234.0, 3.0], $totals);

        $spans = $this->closedSpans('apiPlatform.paginator.getTotalItems');
        self::assertCount(2, $spans);
        self::assertSame(FakePaginator::class.'::getTotalItems', $spans[0]['resource']);
        $traced = array_map(static fn (array $span): float => (float) $span['attributes']['apiPlatform.totalItems'], $spans);
        sort($traced);
        self::assertSame([3.0, 1234.0], $traced);
    }

    public function testOnlyBigQueriesKeepASpan(): void
    {
        $this->executeQuery(100);
        self::assertSame([], $this->closedSpans('doctrine.query'));

        $this->executeQuery(101);
        $spans = $this->closedSpans('doctrine.query');
        self::assertCount(1, $spans);
        self::assertSame(101.0, (float) $spans[0]['attributes']['doctrine.resultCount']);
    }

    /** @return list<array<string, mixed>> */
    private function closedSpans(string $name): array
    {
        $spans = [];
        foreach (\dd_trace_serialize_closed_spans()['chunks'] ?? [] as $chunk) {
            array_push($spans, ...$chunk['spans']);
        }

        return array_values(array_filter($spans, static fn (array $span): bool => $span['name'] === $name));
    }

    private function executeQuery(int $resultCount): void
    {
        $hydrator = $this->createStub(AbstractHydrator::class);
        $hydrator->method('hydrateAll')->willReturn(range(1, $resultCount));
        $entityManager = $this->createStub(EntityManagerInterface::class);
        $entityManager->method('getConfiguration')->willReturn($this->createStub(Configuration::class));
        $entityManager->method('newHydrator')->willReturn($hydrator);

        $query = new class($entityManager, $this->createStub(Result::class)) extends AbstractQuery {
            public function __construct(EntityManagerInterface $em, private readonly Result $result)
            {
                parent::__construct($em);
                $this->setResultSetMapping(new ResultSetMapping());
            }

            public function getSQL(): string
            {
                return '';
            }

            protected function _doExecute(): Result
            {
                return $this->result;
            }
        };
        $query->execute();
    }
}

final readonly class TraceUser implements UserInterface, DatadogUserInterface
{
    public function __construct(private string $id)
    {
    }

    public function getRoles(): array
    {
        return [];
    }

    public function getUserIdentifier(): string
    {
        return $this->id;
    }

    public function getDatadogMetadata(): array
    {
        return ['role' => 'test'];
    }
}

final readonly class Item
{
    public function __construct(private int $id)
    {
    }

    public function getId(): int
    {
        return $this->id;
    }
}

final class NestedProvider implements \ApiPlatform\State\ProviderInterface
{
    public function provide(\ApiPlatform\Metadata\Operation $operation, array $uriVariables = [], array $context = []): object
    {
        if (7 === $uriVariables['id']) {
            $this->provide($operation, ['id' => 99]);
        }

        return new Item($uriVariables['id']);
    }
}

final readonly class WriteProcessor implements \ApiPlatform\State\ProcessorInterface
{
    public function __construct(private ?self $inner = null)
    {
    }

    public function process(mixed $data, \ApiPlatform\Metadata\Operation $operation, array $uriVariables = [], array $context = []): mixed
    {
        if (!$this->inner) {
            return $data;
        }
        $this->inner->process($data, $operation);

        return new Response();
    }
}

final readonly class FakePaginator implements \ApiPlatform\State\Pagination\PaginatorInterface, \IteratorAggregate
{
    public function __construct(private int $total)
    {
    }

    public function getTotalItems(): float
    {
        return $this->total;
    }

    public function getCurrentPage(): float
    {
        return 1.0;
    }

    public function getItemsPerPage(): float
    {
        return 30.0;
    }

    public function getLastPage(): float
    {
        return 1.0;
    }

    public function count(): int
    {
        return 0;
    }

    public function getIterator(): \Traversable
    {
        return new \EmptyIterator();
    }
}
