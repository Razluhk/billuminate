<!--
SPDX-FileCopyrightText: 2026 Razluhk
SPDX-License-Identifier: AGPL-3.0-or-later
-->

## What and why

<!-- One change per pull request. For a display problem: which format and field (BT-…). -->

## Checked

- [ ] `php tests/php/run.php`
- [ ] `php tools/phpstan/phpstan.phar analyse` (after `bash scripts/phpstan-deps.sh`)
- [ ] `cd billuminate && npm run lint && npm test`
- [ ] `npm run build`, and the rebuilt `billuminate/js/` is committed with changes in `src/`
- [ ] New user-facing text is in every file of `billuminate/l10n/` (`py -3.11 scripts/l10n.py check`)
- [ ] Test invoices are invented or carry a licence that allows sharing them (see `tests/fixtures/README.md`)
- [ ] I agree to the licence terms for contributions in [CONTRIBUTING.md](../CONTRIBUTING.md#licence): AGPL-3.0-or-later, plus a licence grant to the maintainer
