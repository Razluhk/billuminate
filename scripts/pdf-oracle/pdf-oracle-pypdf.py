#!/usr/bin/env python3
# SPDX-FileCopyrightText: 2026 Chris Funk
# SPDX-License-Identifier: AGPL-3.0-or-later
"""Second, independent oracle for the PDF reader: pypdf.

scripts/pdf-oracle/pdf-oracle-compare.sh compares the app's reader with the library it
replaced; that library is not always right (it keeps the line break before
"endstream" as data). This script reads the result file of that run and checks
the new reader's attachments against what pypdf extracts from the same file.

Usage:  py -3.11 scripts/pdf-oracle/pdf-oracle-pypdf.py <result.txt> <corpus-dir>

Prints one line per file whose attachments differ from pypdf's, and the counts.
"""
import hashlib
import json
import os
import sys

import pypdf


def main() -> int:
    result_file, corpus = sys.argv[1], sys.argv[2]
    same = differ = unreadable = 0
    for line in open(result_file, encoding="utf-8"):
        parts = line.rstrip("\n").split("\t")
        if len(parts) < 4 or parts[0] == "CRASH":
            continue
        status, rel, _, listing = parts[0], parts[1], parts[2], parts[3]
        # "corpus/<dir>/<file>" in the result, "<dir>/<file>" on disk.
        path = os.path.join(corpus, rel.split("/", 1)[1].replace("/", os.sep))
        mine = sorted(json.loads(listing))
        try:
            theirs = []
            for name, blobs in pypdf.PdfReader(path).attachments.items():
                for blob in blobs:
                    theirs.append("%s|%s" % (name, hashlib.md5(blob).hexdigest()))
        except Exception as exc:  # pypdf raises many kinds; the file is simply not comparable
            unreadable += 1
            print("PYPDF-UNREADABLE\t%s\t%s" % (rel, type(exc).__name__))
            continue
        mine_nm = sorted("%s|%s" % (m.split("|")[0], m.split("|")[2]) for m in mine)
        if mine_nm == sorted(theirs):
            same += 1
        else:
            differ += 1
            print("DIFFERS-FROM-PYPDF\t%s\t%s\tmine=%s\tpypdf=%s" % (status, rel, mine_nm, sorted(theirs)))
    print("same as pypdf: %d, differs: %d, pypdf could not read: %d" % (same, differ, unreadable))
    return 0


if __name__ == "__main__":
    sys.exit(main())
