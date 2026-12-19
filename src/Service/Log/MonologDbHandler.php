<?php

declare(strict_types=1);

namespace App\Service\Log;

use Carbon\CarbonImmutable;
use Doctrine\DBAL\Connection;
use Doctrine\DBAL\ParameterType;
use Monolog\Handler\AbstractProcessingHandler;
use Monolog\Level;
use Monolog\LogRecord;
use Symfony\Component\DependencyInjection\Attribute\AsAlias;
use Symfony\Component\DependencyInjection\Attribute\Target;
use Symfony\Component\Serializer\SerializerInterface;
use Symfony\Component\Uid\Uuid;
use Throwable;

use function array_flip;
use function array_intersect_key;
use function array_key_exists;
use function is_string;

/**
 * Writes log records through the dedicated "logger" DBAL connection.
 *
 * It is a separate DB connection (own session), so the INSERT is auto-committed independently of the
 * transaction opened on the default connection (e.g. by the command.bus doctrine_transaction middleware):
 * the log row survives a rollback of the business transaction.
 */
#[AsAlias(id: 'app.monolog.db_handler')]
class MonologDbHandler extends AbstractProcessingHandler
{
    public const string CONTEXT_MESSAGE  = 'message';
    public const string CONTEXT_SITE_ID  = 'site_id';
    public const string CONTEXT_METHOD   = 'method';
    public const string CONTEXT_URL      = 'url';
    public const string CONTEXT_HEADERS  = 'headers';
    public const string CONTEXT_REQUEST  = 'request';
    public const string CONTEXT_RESPONSE = 'response';
    public const string CONTEXT_CONTEXT  = 'context';
    public const string CONTEXT_PAYLOAD  = 'payload';

    /** Columns update() may change; "id", "created_at" and "updated_at" are managed by the handler. */
    private const array UPDATABLE_COLUMNS = [
        self::CONTEXT_MESSAGE,
        self::CONTEXT_SITE_ID,
        self::CONTEXT_METHOD,
        self::CONTEXT_URL,
        self::CONTEXT_HEADERS,
        self::CONTEXT_REQUEST,
        self::CONTEXT_RESPONSE,
        self::CONTEXT_CONTEXT,
        self::CONTEXT_PAYLOAD,
    ];

    private const array PREPARE_CONTEXT_COLUMNS = [
        self::CONTEXT_HEADERS,
        self::CONTEXT_REQUEST,
        self::CONTEXT_RESPONSE,
        self::CONTEXT_CONTEXT,
        self::CONTEXT_PAYLOAD,
    ];

    public function __construct(
        #[Target('logger')]
        private readonly Connection $connection,
        private readonly SerializerInterface $serializer,
        int|string|Level $level = Level::Debug,
        bool $bubble = true,
    ) {
        parent::__construct($level, $bubble);
    }

    /**
     * @param array<string, mixed> $fields column name => value; columns outside UPDATABLE_COLUMNS are ignored
     */
    public function update(Uuid $id, array $fields): void
    {
        $fields = array_intersect_key($fields, array_flip(self::UPDATABLE_COLUMNS));

        if ($fields === []) {
            return;
        }

        try {
            // only the passed fields are prepared, the others must stay untouched
            foreach (self::PREPARE_CONTEXT_COLUMNS as $name) {
                if (array_key_exists($name, $fields)) {
                    $fields[$name] = $this->prepareContext($fields[$name]);
                }
            }

            if (array_key_exists('site_id', $fields)) {
                $fields['site_id'] = $this->siteId($fields['site_id']);
            }

            $this->connection->update(
                'logs',
                [...$fields, 'updated_at' => CarbonImmutable::now()],
                ['id' => $id->toBinary()],
                ['updated_at' => 'datetime_immutable', 'id' => ParameterType::BINARY, 'site_id' => ParameterType::BINARY],
            );
        } catch (Throwable) {
            // Same rule as write(): logging must never break the request.
        }
    }

    protected function write(LogRecord $record): void
    {
        $context = $record->context;
        $now     = CarbonImmutable::now();
        $id      = $context['id'] ?? null;

        try {
            $this->connection->insert('logs', [
                'id'         => ($id instanceof Uuid ? $id : Uuid::v7())->toBinary(),
                'created_at' => $now,
                'updated_at' => $now,
                'message'    => $record->message,
                'site_id'    => $this->siteId($context['siteId'] ?? null),
                'method'     => $context['method'] ?? null,
                'url'        => $context['url'] ?? null,
                'headers'    => $this->prepareContext($context['headers'] ?? null),
                'request'    => $this->prepareContext($context['request'] ?? null),
                'response'   => $this->prepareContext($context['response'] ?? null),
                'context'    => $this->prepareContext($context['context'] ?? null),
                'payload'    => $this->prepareContext($context['payload'] ?? null),
            ], [
                'id'         => ParameterType::BINARY,
                'created_at' => 'datetime_immutable',
                'updated_at' => 'datetime_immutable',
                'site_id'    => ParameterType::BINARY,
            ]);
        } catch (Throwable $e) {
            // A failing log write must never break the request that is being logged.
            // error_log(sprintf('DB log write failed: %s', $e->getMessage()));
        }
    }

    private function siteId(mixed $siteId): ?string
    {
        if ($siteId instanceof Uuid) {
            return $siteId->toBinary();
        }

        if (is_string($siteId) && Uuid::isValid($siteId)) {
            return Uuid::fromString($siteId)->toBinary();
        }

        return null;
    }

    private function prepareContext(mixed $context): ?string
    {
        if ($context === null) {
            return null;
        }

        return is_string($context) ? $context : $this->serializer->serialize($context, 'json');
    }
}
