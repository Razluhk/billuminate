<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

// Events of the Files and Viewer apps, which are not part of OCP. Only read
// by PHPStan (phpstan.neon, scanFiles); never loaded by the app.

namespace OCA\Files\Event {
    class LoadAdditionalScriptsEvent extends \OCP\EventDispatcher\Event {
    }
}

namespace OCA\Files_Sharing\Event {
    class BeforeTemplateRenderedEvent extends \OCP\EventDispatcher\Event {
        public function getShare(): \OCP\Share\IShare {
            throw new \LogicException('stub');
        }

        public function getScope(): ?string {
            throw new \LogicException('stub');
        }
    }
}

namespace OCA\Viewer\Event {
    class LoadViewer extends \OCP\EventDispatcher\Event {
    }
}
