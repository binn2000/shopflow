"""Append keys to both ARB files at once so English and Vietnamese never drift.

Usage: python3 tool/arb_add.py <<'JSON' ... JSON
Input: {"key": ["English", "Tiếng Việt", {placeholders-meta or null}]}
"""
import json, sys, collections

def load(p):
    try:
        return json.load(open(p), object_pairs_hook=collections.OrderedDict)
    except FileNotFoundError:
        return collections.OrderedDict()

en = load('lib/l10n/app_en.arb'); vi = load('lib/l10n/app_vi.arb')
en.setdefault('@@locale', 'en'); vi.setdefault('@@locale', 'vi')
for key, (e, v, meta) in json.load(sys.stdin).items():
    en[key] = e; vi[key] = v
    if meta: en['@' + key] = {'placeholders': meta}
for p, d in (('lib/l10n/app_en.arb', en), ('lib/l10n/app_vi.arb', vi)):
    json.dump(d, open(p, 'w'), ensure_ascii=False, indent=2); open(p, 'a').write('\n')
