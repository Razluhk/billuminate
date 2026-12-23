<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 *
 * The probe asks for many files at once. What goes wrong with one of them,
 * or with the cache, must not cost the answer for the others.
 */

declare(strict_types=1);

require_once __DIR__ . '/ocp.php';

use OCA\Zirpi\Controller\DocumentController;
use OCA\Zirpi\Service\Detector;
use OCA\Zirpi\Service\DocumentPages;
use OCA\Zirpi\Service\FailureLog;
use OCA\Zirpi\Service\FileProbe;

/** A file that holds $content; $fails throws in its place when its type is asked for. */
$prFile = static fn (int $id, string $content, ?\Throwable $fails = null): \OCP\Files\File => new class($id, $content, $fails) implements \OCP\Files\File {
    public int $opened = 0;
    public function __construct(private readonly int $id, private readonly string $content, private readonly ?\Throwable $fails) {
    }
    public function getId(): int {
        return $this->id;
    }
    public function getName(): string {
        return $this->id . '.xml';
    }
    public function getPath(): string {
        return '/files/' . $this->getName();
    }
    public function getMimeType(): string {
        return $this->fails === null ? 'application/xml' : throw $this->fails;
    }
    public function getSize(): int {
        return strlen($this->content);
    }
    public function getEtag(): string {
        return 'v1';
    }
    public function getContent(): string {
        return $this->content;
    }
    public function fopen(string $mode) {
        $this->opened++;
        $stream = fopen('php://memory', 'r+b');
        fwrite($stream, $this->content);
        rewind($stream);
        return $stream;
    }
    public function getStorage(): object {
        return new class {
            public function instanceOfStorage(string $class): bool {
                return false;
            }
        };
    }
    public function getParent(): \OCP\Files\Node {
        return $this;
    }
};

/** The cache; $broken names the calls that throw. */
$prCache = static fn (array $broken = []): \OCP\ICacheFactory => new class($broken) implements \OCP\ICacheFactory, \OCP\ICache {
    /** @var array<string, mixed> */
    public array $kept = [];
    public function __construct(private readonly array $broken) {
    }
    private function may(string $call): void {
        if (in_array($call, $this->broken, true)) {
            throw new \RuntimeException("cache away: {$call}");
        }
    }
    public function createDistributed(string $prefix = ''): \OCP\ICache {
        $this->may('create');
        return $this;
    }
    public function get(string $key): mixed {
        $this->may('get');
        return $this->kept[$key] ?? null;
    }
    public function set(string $key, mixed $value, int $ttl = 0): bool {
        $this->may('set');
        $this->kept[$key] = $value;
        return true;
    }
};

$prLogger = static fn (): \Psr\Log\LoggerInterface => new class implements \Psr\Log\LoggerInterface {
    /** @var list<string> */
    public array $lines = [];
    public function info(string $message, array $context = []): void {
        $this->lines[] = $message;
    }
    public function error(string $message, array $context = []): void {
        $this->lines[] = $message;
    }
};

$prApps = new class implements \OCP\App\IAppManager {
    public function getAppVersion(string $appId): string {
        return '1';
    }
};
$prPages = static fn (\Psr\Log\LoggerInterface $logger): DocumentPages => new DocumentPages(
    new class implements \OCP\IRequest {
    },
    new class implements \OCP\IL10N {
        public function t(string $text, array $parameters = []): string {
            return $text;
        }
        public function getLanguageCode(): string {
            return 'en';
        }
    },
    $prApps,
    new FailureLog($logger),
    new class implements \OCP\IDateTimeZone {
    },
);
$prProbe = static fn (\OCP\ICacheFactory $cache, \Psr\Log\LoggerInterface $logger): FileProbe => new FileProbe($prApps, $cache, new FailureLog($logger));

/**
 * The answer for the ids of $nodes; a Throwable in place of a file is thrown
 * when the file is looked up.
 *
 * @param array<int, \OCP\Files\File|\Throwable> $nodes
 * @return array<int|string, string>
 */
$prAsk = static function (array $nodes, ?\OCP\ICacheFactory $cache = null, ?\Closure $act = null) use ($prCache, $prLogger, $prPages, $prProbe): mixed {
    $folder = new class($nodes) implements \OCP\Files\Folder, \OCP\Files\IRootFolder {
        public function __construct(private readonly array $nodes) {
        }
        public function getUserFolder(string $userId): \OCP\Files\Folder {
            return $this;
        }
        public function getById(int $id): array {
            $node = $this->nodes[$id] ?? null;
            return $node instanceof \Throwable ? throw $node : array_filter([$node]);
        }
        public function getId(): int {
            return 1;
        }
        public function getPath(): string {
            return '/';
        }
        public function getParent(): \OCP\Files\Node {
            return $this;
        }
        public function getStorage(): mixed {
            return null;
        }
    };
    $session = new class implements \OCP\IUserSession, \OCP\IUser {
        public function getUser(): \OCP\IUser {
            return $this;
        }
        public function getUID(): string {
            return 'demo';
        }
    };
    $request = new class implements \OCP\IRequest {
    };
    $l = new class implements \OCP\IL10N {
        public function t(string $text, array $parameters = []): string {
            return $text;
        }
        public function getLanguageCode(): string {
            return 'en';
        }
    };
    $controller = new DocumentController('zirpi', $request, $folder, $session, $l, $prPages($prLogger()), $prProbe($cache ?? $prCache(), $prLogger()));
    // $act asks another endpoint of the same controller instead of the probe.
    return $act !== null ? $act($controller) : (array)$controller->probe(implode(',', array_keys($nodes)))->getData()['formats'];
};

$prUbl = (string)file_get_contents(TESTS_ROOT . '/fixtures/ubl/01.01a-INVOICE_ubl.xml');
$prCii = (string)file_get_contents(TESTS_ROOT . '/fixtures/cii/01.01a-INVOICE_uncefact.xml');
$prAway = new \RuntimeException('storage away');

check($prAsk([11 => $prFile(11, $prUbl), 12 => $prFile(12, '<a/>'), 13 => $prFile(13, $prCii)]) === [11 => Detector::UBL_INVOICE, 12 => Detector::NONE, 13 => Detector::CII], 'three files, three answers');
check($prAsk([11 => $prFile(11, $prUbl), 12 => $prAway, 13 => $prFile(13, $prCii)]) === [11 => Detector::UBL_INVOICE, 12 => FileProbe::PROBE_LATER, 13 => Detector::CII], 'a lookup that fails for the second file: it is asked about later, the others keep their answer');
check($prAsk([11 => $prFile(11, $prUbl), 12 => $prFile(12, $prUbl, $prAway), 13 => $prFile(13, $prCii)]) === [11 => Detector::UBL_INVOICE, 12 => FileProbe::PROBE_LATER, 13 => Detector::CII], 'the same for a file whose type cannot be read');
check($prAsk([11 => $prFile(11, $prUbl), 12 => new \OCP\Files\NotFoundException(), 13 => $prFile(13, $prCii)]) === [11 => Detector::UBL_INVOICE, 13 => Detector::CII], 'a file that is not there has no answer, as before');

// Review 2026-12-21, P2.8: the same failing storage when the file is opened
// or summed up gives the answer of an unreadable file, not an exception the
// framework turns into its own error page.
$prShow = $prAsk([12 => $prAway], null, static fn (DocumentController $c): mixed => $c->show('12'));
check($prShow->getStatus() === 404 && str_contains($prShow->getData(), 'The file could not be read.'), 'a storage that fails while the file is opened: the page says the file could not be read');
$prSummary = $prAsk([12 => $prAway], null, static fn (DocumentController $c): mixed => $c->summary('12'));
check($prSummary->getStatus() === 404 && $prSummary->getData() === [], 'the same for the summary: no text, the button says copying did not work');
$prGone = $prAsk([12 => new \OCP\Files\NotFoundException()], null, static fn (DocumentController $c): mixed => $c->show('12'));
check($prGone->getStatus() === 404 && str_contains($prGone->getData(), 'File not found.'), 'a file that is not there is still not found');

// Code review 2026-12-22: the same on a public link, where a failing storage
// read as a file that is not there.
$prPublic = static function (mixed $found) use ($prCache, $prLogger, $prPages, $prProbe): \OCA\Zirpi\Controller\PublicDocumentController {
    $manager = new class($found) implements \OCP\Share\IManager, \OCP\Share\IShare {
        public function __construct(private readonly mixed $found) {
        }
        public function getShareByToken(string $token): \OCP\Share\IShare {
            return $this;
        }
        public function getShareType(): int {
            return self::TYPE_LINK;
        }
        public function getPermissions(): int {
            return \OCP\Constants::PERMISSION_READ;
        }
        public function getNode(): mixed {
            return $this;
        }
        public function getFirstNodeById(int $id): mixed {
            return $this->found instanceof \Throwable ? throw $this->found : $this->found;
        }
        public function getHideDownload(): bool {
            return false;
        }
        public function getAttributes(): mixed {
            return null;
        }
    };
    $request = new class implements \OCP\IRequest {
    };
    $session = new class implements \OCP\ISession {
    };
    $l = new class implements \OCP\IL10N {
        public function t(string $text, array $parameters = []): string {
            return $text;
        }
    };
    return new \OCA\Zirpi\Controller\PublicDocumentController('zirpi', $request, $session, $manager, $l, $prPages($prLogger()), $prProbe($prCache(), $prLogger()));
};
$prShared = $prPublic($prAway)->show('token', '12');
check($prShared->getStatus() === 404 && str_contains($prShared->getData(), 'The file could not be read.') && $prPublic($prAway)->summary('token', '12')->getData() === [], 'public link: a storage that fails says the file could not be read');
$prSharedGone = $prPublic(new \OCP\Files\NotFoundException())->show('token', '12');
check($prSharedGone->getStatus() === 404 && str_contains($prSharedGone->getData(), 'File not found.') && str_contains($prPublic(null)->show('token', '12')->getData(), 'File not found.'), 'public link: a file that is not there is not found');
check(($prPublic($prFile(12, $prUbl))->summary('token', '12')->getData()['text'] ?? '') !== '', 'public link: a file that is there has its summary');

foreach (['create', 'get', 'set'] as $prCall) {
    check($prAsk([11 => $prFile(11, $prUbl), 13 => $prFile(13, $prCii)], $prCache([$prCall])) === [11 => Detector::UBL_INVOICE, 13 => Detector::CII], "a cache that fails ({$prCall}) costs no answer");
}

$prKept = $prCache();
$prLog = $prLogger();
$prService = $prProbe($prKept, $prLog);
$prOnce = $prFile(11, $prUbl);
check($prService->format($prOnce, true) === Detector::UBL_INVOICE && $prService->format($prOnce, true) === Detector::UBL_INVOICE && $prOnce->opened === 1 && count($prKept->kept) === 1, 'a file is opened once, then the cache answers');
check($prService->format($prOnce, false) === Detector::NONE, 'a file that may not be downloaded is no invoice, whatever the cache holds');
check($prLog->lines === [], 'nothing to log while nothing fails');
$prProbe($prCache(['set']), $prLog)->format($prOnce, true);
check(count($prLog->lines) === 1, 'a cache that fails is logged');

// External review 2026-12-23: a table left out files without a word. The
// answer now counts them, and an empty file has a line with the reason.
$prBig = $prFile(14, '<a>' . str_repeat(' ', 20 * 1024 * 1024) . '</a>');
$prTable = $prAsk([11 => $prFile(11, $prUbl), 12 => $prFile(12, '<a/>'), 13 => $prFile(13, ''), 14 => $prBig, 15 => $prAway], null, static fn (DocumentController $c): mixed => $c->table('11,12,13,14,15,16')->getData());
check([$prTable['invoices'], $prTable['failed'], $prTable['skipped']] === [1, 4, 1], 'table: one invoice, four files with a reason, one without an invoice');
check(str_contains($prTable['rows'], '13.xml') && str_contains($prTable['rows'], 'The file is empty.') && str_contains($prTable['rows'], '14.xml') && str_contains($prTable['rows'], 'File too large') && !str_contains($prTable['rows'], '12.xml'), 'table: the empty file and the large one are named with the reason');
// All tests share one process: 20 MB kept here would count in the peak that
// ReaderTest.php measures.
unset($prBig);
