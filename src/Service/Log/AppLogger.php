<?php

declare(strict_types=1);

namespace App\Service\Log;

use BadMethodCallException;
use Psr\Log\LoggerInterface;
use Stringable;
use Symfony\Component\DependencyInjection\Attribute\Autowire;
use Symfony\Component\HttpFoundation\Request;
use Symfony\Component\Uid\Uuid;

use function call_user_func_array;
use function method_exists;
use function sprintf;

/**
 * @method void emergency(Stringable|string $message, array $context = [])
 * @method void alert(Stringable|string $message, array $context = [])
 * @method void critical(Stringable|string $message, array $context = [])
 * @method void error(Stringable|string $message, array $context = [])
 * @method void warning(Stringable|string $message, array $context = [])
 * @method void notice(Stringable|string $message, array $context = [])
 * @method void info(Stringable|string $message, array $context = [])
 * @method void debug(Stringable|string $message, array $context = [])
 * @method void log($level, Stringable|string $message, array $context = [])
 */
readonly class AppLogger
{
    public function __construct(
        #[Autowire(service: 'monolog.logger.app.db')]
        private LoggerInterface $logger,
        private MonologDbHandler $dbHandler,
    ) {
    }

    public function __call(string $name, array $arguments)
    {
        if (method_exists($this->logger, $name)) {
            return call_user_func_array([$this->logger, $name], $arguments);
        }

        throw new BadMethodCallException(sprintf('Method "%s" is not defined in "%s"', $name, static::class));
    }

    /**
     * @param array<string, mixed> $fields column name => value; see MonologDbHandler::UPDATABLE_COLUMNS
     */
    public function update(Uuid $id, array $fields): void
    {
        $this->dbHandler->update($id, $fields);
    }

    /**
     * Pass $logId only when the row has to be updated later; without it the ID is generated on write.
     */
    public static function contextFromRequest(Request $request, array $context = [], ?Uuid $logId = null): array
    {
        return [
            'id'       => $logId,
            'siteId'   => $context[MonologDbHandler::CONTEXT_SITE_ID] ?? $context['siteId'] ?? null,
            'method'   => $context[MonologDbHandler::CONTEXT_METHOD] ?? $request->getMethod(),
            'url'      => $context[MonologDbHandler::CONTEXT_URL] ?? $request->getRequestUri(),
            'request'  => $context[MonologDbHandler::CONTEXT_REQUEST] ?? null,
            'headers'  => $context[MonologDbHandler::CONTEXT_HEADERS] ?? null,
            'response' => $context[MonologDbHandler::CONTEXT_RESPONSE] ?? null,
            'content'  => $context[MonologDbHandler::CONTEXT_CONTENT] ?? null,
            'payload'  => $context[MonologDbHandler::CONTEXT_PAYLOAD] ?? null,
        ];
    }
}
