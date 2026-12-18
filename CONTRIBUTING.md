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
  cd waxbill && npm ci && npm run lint && npm test && npm run build
  ```

  PHPStan runs at level 9 with no findings, ESLint with the Nextcloud
  configuration; a change keeps it that way.

  The CI rebuilds the bundle and fails when `waxbill/js/` does not match
  the source, so commit the rebuilt `js/main.js` together with changes in `src/`.
- New user-facing strings need an entry in every file of `waxbill/l10n/`;
  `py -3.11 scripts/l10n.py check` lists what is missing and
  `py -3.11 scripts/l10n.py sync` writes the `.js` files.
- New source files carry an SPDX header (`AGPL-3.0-or-later`).

## Commit messages

Subjects follow [Conventional Commits](https://www.conventionalcommits.org)
with a scope, in the imperative, lower case, without a full stop and at most
72 characters: `fix(print): drop a print once the viewer is closed`. The types
are feat, fix, docs, test, refactor, perf, build, ci and chore; scopes name the
part of the app, such as viewer, print, share, girocode, reader or l10n.

In two to five lines, the body says what was wrong for the user and why it is
solved this way. One topic per commit, with its tests and its line in
`waxbill/CHANGELOG.md`. Nothing checks this automatically, and a pull request
is not turned down over its wording.

## Licence

Contributions are published under the AGPL-3.0-or-later, like the rest of
the app, and stay available under it in this repository.

So that the app can also be offered under other terms later (for example
together with a commercial extension), the maintainer needs that right for
every part of it. By opening a pull request you therefore also grant Razluhk
a perpetual, worldwide, non-exclusive, royalty-free and irrevocable licence
to use, modify, sublicense and distribute your contribution under other
licence terms as well. You confirm that the contribution is your own work, or
that you have the right to contribute it under these terms.
