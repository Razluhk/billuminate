<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * As much of Nextcloud's public API as ProbeTest.php needs to run the probe
 * without a server. Only names and the members the app calls; PHPStan checks
 * the calls against the real API (phpstan.neon).
 */

declare(strict_types=1);

namespace OCP {
    interface IL10N {
        public function t(string $text, array $parameters = []): string;
    }
    interface IRequest {
    }
    interface IUser {
        public function getUID(): string;
    }
    interface IUserSession {
        public function getUser(): ?IUser;
    }
    interface ICache {
        public function get(string $key): mixed;
        public function set(string $key, mixed $value, int $ttl = 0): bool;
    }
    interface ICacheFactory {
        public function createDistributed(string $prefix = ''): ICache;
    }
    interface IDateTimeZone {
    }
    interface ISession {
    }
    final class Constants {
        public const PERMISSION_READ = 1;
    }
}

namespace OCP\Share {
    interface IShare {
        public const TYPE_LINK = 3;
        public const TYPE_EMAIL = 4;
        public function getShareType(): int;
        public function getPermissions(): int;
        public function getNode(): mixed;
        public function getHideDownload(): bool;
        public function getAttributes(): mixed;
    }
    interface IManager {
        public function getShareByToken(string $token): IShare;
    }
}

namespace OCP\App {
    interface IAppManager {
        public function getAppVersion(string $appId): string;
    }
}

namespace OCP\AppFramework {
    class App {
    }
    abstract class Controller {
        public function __construct(protected string $appName, protected \OCP\IRequest $request) {
        }
    }
    abstract class PublicShareController extends Controller {
        public function __construct(string $appName, \OCP\IRequest $request, protected \OCP\ISession $session) {
            parent::__construct($appName, $request);
        }
        public function getToken(): string {
            return 'token';
        }
    }
    final class Http {
        public const STATUS_OK = 200;
        public const STATUS_BAD_REQUEST = 400;
        public const STATUS_UNAUTHORIZED = 401;
        public const STATUS_FORBIDDEN = 403;
        public const STATUS_NOT_FOUND = 404;
        public const STATUS_LOCKED = 423;
        public const STATUS_INTERNAL_SERVER_ERROR = 500;
    }
}

namespace OCP\AppFramework\Bootstrap {
    interface IBootstrap {
    }
}

namespace OCP\AppFramework\Http {
    class JSONResponse {
        public function __construct(private readonly mixed $data, private readonly int $status = 200) {
        }
        public function getData(): mixed {
            return $this->data;
        }
        public function getStatus(): int {
            return $this->status;
        }
    }
    class EmptyContentSecurityPolicy {
    }
    class DataDisplayResponse {
        /** @var array<string, string> */
        private array $headers;
        public function __construct(private readonly string $data, private readonly int $status = 200, array $headers = []) {
            $this->headers = $headers;
        }
        public function getData(): string {
            return $this->data;
        }
        public function getStatus(): int {
            return $this->status;
        }
        public function setContentSecurityPolicy(EmptyContentSecurityPolicy $policy): void {
        }
        public function addHeader(string $name, string $value): void {
            $this->headers[$name] = $value;
        }
        public function setETag(string $etag): void {
        }
    }
}

namespace OCP\Files {
    class NotFoundException extends \Exception {
    }
    class NotPermittedException extends \Exception {
    }
    interface Node {
        public function getId(): int;
        public function getPath(): string;
        public function getParent(): Node;
        public function getStorage(): mixed;
    }
    interface File extends Node {
        public function getName(): string;
        public function getMimeType(): string;
        public function getSize(): int|float;
        public function getEtag(): string;
        /** @return resource|false */
        public function fopen(string $mode);
    }
    interface Folder extends Node {
        /** @return list<Node> */
        public function getById(int $id): array;
    }
    interface IRootFolder {
        public function getUserFolder(string $userId): Folder;
    }
}

namespace Psr\Log {
    interface LoggerInterface {
        public function info(string $message, array $context = []): void;
        public function error(string $message, array $context = []): void;
    }
}
