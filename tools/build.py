#!/usr/bin/env python3
"""Сборка листалки и лендинга СВОИ.

1. Скачать полосы холста (project/*.dc.html) в папку canvas/ и картинки (/_blob/<id>) в canvas/blobs/.
2. node tools/render.js canvas '<ISSUE json>'  -> tools/pages.json
3. python3 tools/build.py  -> svoi/vypusk/index.html (+ img/), svoi/index.html
"""
import json, os, re, shutil
from PIL import Image

ROOT = os.path.dirname(os.path.dirname(os.path.abspath(__file__)))
T = os.path.join(ROOT, 'tools')
OUT = os.path.join(ROOT, 'svoi')

def main():
    d = json.load(open(os.path.join(T, 'pages.json')))
    img = os.path.join(OUT, 'vypusk', 'img')
    ext = {f.split('.')[0]: f for f in os.listdir(img)}
    missing = [b for b in d['blobs'] if b not in ext]
    if missing: raise SystemExit('нет картинок: %s' % missing)
    fix = lambda h, pre: re.sub(r'/_blob/([0-9a-f]{32})', lambda m: pre + ext[m.group(1)], h)
    # листалка: шаблон оболочки = текущий vypusk/index.html, меняем только полосы
    vp = os.path.join(OUT, 'vypusk', 'index.html'); s = open(vp).read()
    tpl = ['<template data-title="%s">%s</template>' % (p['title'].replace('"', '&quot;'), fix(p['html'], 'img/')) for p in d['pages']]
    a = s.find('<div id="pages" hidden>'); b = s.find('<!--/PAGES-->')
    if a < 0 or b < 0: raise SystemExit('в vypusk/index.html нет маркеров полос')
    s = s[:a] + '<div id="pages" hidden>\n' + '\n'.join(tpl) + '\n</div>\n' + s[b:]
    open(vp, 'w').write(s)
    # лендинг: обложка = первая полоса
    L = open(os.path.join(T, 'landing.template.html')).read()
    L = L.replace('<!--COVER-->', fix(d['pages'][0]['html'], 'vypusk/img/'))
    open(os.path.join(OUT, 'index.html'), 'w').write(L)
    print('ok:', len(d['pages']), 'полос')

if __name__ == '__main__':
    main()
