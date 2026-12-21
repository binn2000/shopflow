"""Apply exact-text replacements to a Dart file and add the l10n import.

Used while converting screens; fails loudly when a snippet is missing."""
import re, sys

IMPORT = "import '{rel}core/l10n/locale_controller.dart';"

def edit(path, pairs, depth=3, import_l10n=True):
    s = open(path).read()
    for a, b in pairs:
        if a not in s:
            print('MISSING in', path, '->', a[:70].replace('\n', '\\n'))
            continue
        s = s.replace(a, b)
    if import_l10n and 'locale_controller.dart' not in s:
        imp = IMPORT.format(rel='../' * depth)
        idx = [m.end() for m in re.finditer(r"^import .*;\n", s, re.M)][-1]
        s = s[:idx] + imp + "\n" + s[idx:]
    open(path, 'w').write(s)
