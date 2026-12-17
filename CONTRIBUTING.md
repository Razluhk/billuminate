# Contributing

Thanks for helping. Bug reports, sample-free descriptions of wrongly shown
fields, translations and focused pull requests are all welcome.

## Before you open an issue

- **Never attach a real invoice.** Issues are public, and invoices carry
  names, addresses, bank accounts and amounts of other people and companies.
  Build a file without real data, or name the field and its XML path.
- Security problems go to a private report, see [SECURITY.md](SECURITY.md).

## Pull requests

- Keep one change per pull request.
- Run the checks that apply before you push:

  ```sh
  php tests/php/run.php
  bash scripts/phpstan-deps.sh && php -d memory_limit=1G tools/phpstan/phpstan.phar analyse
  cd billuminate && npm ci && npm run lint && npm test && npm run build
  ```

  PHPStan runs at level 9 with no findings, ESLint with the Nextcloud
  configuration; a change keeps it that way.

  The CI rebuilds the bundle and fails when `billuminate/js/` does not match
  the source, so commit the rebuilt `js/main.js` together with changes in `src/`.
- New user-facing strings need an entry in every file of `billuminate/l10n/`;
  `py -3.11 scripts/l10n.py check` lists what is missing and
  `py -3.11 scripts/l10n.py sync` writes the `.js` files.
- New source files carry an SPDX header (`AGPL-3.0-or-later`).

## Licence

By contributing you agree that your contribution is published under the
AGPL-3.0-or-later, like the rest of the app.
