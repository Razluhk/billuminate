<?php

/**
 * SPDX-FileCopyrightText: 2026 Chris Funk
 * SPDX-License-Identifier: AGPL-3.0-or-later
 */

declare(strict_types=1);

namespace OCA\Zirpi\Service;

use OCA\Zirpi\Service\Styles\BirdStyles;
use OCA\Zirpi\Service\Styles\NarrowStyles;
use OCA\Zirpi\Service\Styles\PrintStyles;
use OCA\Zirpi\Service\Styles\ScreenStyles;

/**
 * The only style sheet of the invoice page, embedded in it.
 *
 * The page runs in an opaque origin and cannot see Nextcloud's theme
 * variables, so light and dark come in as a class on <html> that the viewer
 * component chose (theme=light|dark in the URL). Print always uses the light
 * palette and shows every section one after the other.
 *
 * The order of the parts matters: a later one overrides those before it.
 */
final class Stylesheet {
    public const CSS = ScreenStyles::CSS . "\n" . NarrowStyles::CSS . "\n" . BirdStyles::CSS . "\n" . PrintStyles::CSS;
}
