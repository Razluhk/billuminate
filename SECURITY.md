# Security

This app reads files that come from outside (invoices sent by other parties),
so I am glad about every report on how it handles hostile files.

## Reporting a vulnerability

Please do not open a public issue. Use GitHub's private reporting instead:
on the repository page, "Security", then "Report a vulnerability".

Include what is needed to reproduce the problem. If a file triggers it, build
one without real data; never send a real invoice.

Nextcloud's own bug bounty programme covers Nextcloud and its official apps,
not this app. A problem in Nextcloud itself belongs there.

## Supported versions

I fix problems in the latest release of the app.

## What I want the app to guarantee

- An invoice never runs code in the browser: the page is built on the server,
  every value is escaped, the page has no script and loads nothing, and it is
  shown in a sandboxed frame without any permission.
- XML is parsed without external entities; a document with a DOCTYPE is
  refused.
- Reading a file takes bounded time and memory, whatever the file contains.
- A user only sees files that Nextcloud lets this user read and download.

A way around any of these is a vulnerability.
