# Copyright (C) 2004-2026 The Cacti Group. GPL-2.0-or-later.
"""Builds images/countries.svg and images/countries.json from Natural Earth
1:50m admin-0 countries.

usage: build_countries.py <ne_50m_admin_0_countries.geojson> <out dir> <tolerance>
Both paths must lie inside the working directory.
The input is geojson/ne_50m_admin_0_countries.geojson of
https://github.com/nvkelso/natural-earth-vector; images/ was built with 0.02.
Coordinates are degrees: x = longitude, y = -latitude, rounded to 2 decimals.
"""
import json, math, os, sys

tol = float(sys.argv[3])
# Both paths must resolve inside the working directory and exist; the output
# file names below are fixed, never taken from the input.
base = os.path.realpath(os.getcwd())

def inside(path):
    path = os.path.realpath(path)
    if os.path.commonpath([base, path]) != base:
        sys.exit('path must be inside the working directory: ' + path)
    return path

src = inside(sys.argv[1])
outdir = inside(sys.argv[2])
if not os.path.isfile(src) or not os.path.isdir(outdir):
    sys.exit('usage: build_countries.py <geojson file> <existing out dir> <tolerance>')

def dp(points, tol):
    if len(points) < 3:
        return points
    keep = [False] * len(points); keep[0] = keep[-1] = True
    stack = [(0, len(points) - 1)]
    while stack:
        a, b = stack.pop()
        ax, ay = points[a]; bx, by = points[b]
        dx, dy = bx - ax, by - ay; seg = math.hypot(dx, dy)
        best, idx = 0.0, -1
        for i in range(a + 1, b):
            px, py = points[i]
            d = abs(dy * px - dx * py + bx * ay - by * ax) / seg if seg else math.hypot(px - ax, py - ay)
            if d > best:
                best, idx = d, i
        if best > tol and idx > 0:
            keep[idx] = True; stack += [(a, idx), (idx, b)]
    return [p for p, k in zip(points, keep) if k]

def area(ring):
    # planar area in degrees, corrected for latitude so polar parts are not inflated
    s = 0.0
    for (x1, y1), (x2, y2) in zip(ring, ring[1:] + ring[:1]):
        s += (x1 * y2 - x2 * y1)
    lat = sum(p[1] for p in ring) / len(ring)
    return abs(s) / 2 * math.cos(math.radians(lat))

def fmt(v):
    s = ('%.2f' % v).rstrip('0').rstrip('.')
    return '0' if s in ('-0', '') else s

countries = {}
with open(src, encoding='utf-8') as fh:
    features = json.load(fh)['features']
for f in features:
    p = f['properties']
    code = p.get('ISO_A2_EH') or p.get('ISO_A2')
    if not code or code == '-99' or len(code) != 2:
        continue
    g = f['geometry']
    polys = g['coordinates'] if g['type'] == 'MultiPolygon' else [g['coordinates']]
    parts, rings = [], []
    for poly in polys:
        outer = poly[0]
        parts.append((area(outer), outer))
        for ring in poly:
            r = dp([tuple(pt) for pt in ring], tol)
            if len(r) >= 4 and area(r) > tol * tol:
                rings.append(r)
    if not rings:
        continue
    # the view: the largest part and any part a quarter of its size (Peninsular
    # Malaysia), then every part within a tenth of the view's size of it,
    # repeated so island chains join (Indonesia, the Philippines) while outlying
    # parts stay out (Alaska, Svalbard, French Guiana)
    bbox_of = lambda pts: (min(q[0] for q in pts), min(q[1] for q in pts), max(q[0] for q in pts), max(q[1] for q in pts))
    parts.sort(key=lambda t: -t[0])
    view_pts = [pt for a, ring in parts if a >= parts[0][0] / 4 for pt in ring]
    view = bbox_of(view_pts)
    rest = [ring for a, ring in parts if a < parts[0][0] / 4]
    grown = True
    while grown:
        grown = False
        reach = math.hypot(view[2] - view[0], view[3] - view[1]) / 10
        for ring in list(rest):
            b = bbox_of(ring)
            gap = math.hypot(max(0, b[0] - view[2], view[0] - b[2]), max(0, b[1] - view[3], view[1] - b[3]))
            if gap <= reach:
                view_pts += ring
                rest.remove(ring)
                view = bbox_of(view_pts)
                grown = True
    allpts = [pt for a, ring in parts for pt in ring]
    bb = lambda pts: [round(min(q[0] for q in pts), 2), round(min(q[1] for q in pts), 2), round(max(q[0] for q in pts), 2), round(max(q[1] for q in pts), 2)]
    path = ''.join('M' + ' '.join(fmt(x) + ' ' + fmt(-y) for x, y in r[:-1]) + 'Z' for r in rings)
    entry = {'name': p['NAME'], 'view': bb(view_pts), 'bbox': bb(allpts), 'path': path}
    if code in countries:   # a code split over two features: merge them
        old = countries[code]
        old['path'] += path
        old['bbox'] = [min(old['bbox'][0], entry['bbox'][0]), min(old['bbox'][1], entry['bbox'][1]), max(old['bbox'][2], entry['bbox'][2]), max(old['bbox'][3], entry['bbox'][3])]
        continue
    countries[code] = entry

index = {code: {k: e[k] for k in ('name', 'view', 'bbox')} for code, e in sorted(countries.items())}
with open(os.path.join(outdir, 'countries.json'), 'w', encoding='utf-8') as out:
    json.dump({'source': 'Natural Earth 1:50m Admin 0 Countries 5.x (public domain, naturalearthdata.com), simplified to %s degrees' % tol,
               'projection': 'degrees: x = longitude, y = -latitude; view and bbox are [west, south, east, north]',
               'countries': index}, out, separators=(',', ':'), ensure_ascii=False)
with open(os.path.join(outdir, 'countries.svg'), 'w', encoding='utf-8') as svg:
    svg.write('<svg xmlns="http://www.w3.org/2000/svg" viewBox="-180 -90 360 180">\n')
    svg.write('<!-- Country outlines: Natural Earth 1:50m Admin 0 Countries 5.x (public domain,\n'
              '     naturalearthdata.com), simplified to %s degrees. x = longitude, y = -latitude.\n'
              '     Built by tools/build_countries.py; each path is referenced by its ISO 3166-1 code. -->\n' % tol)
    svg.write('<defs>\n')
    for code, e in sorted(countries.items()):
        svg.write('<path id="%s" vector-effect="non-scaling-stroke" d="%s"/>\n' % (code, e['path']))
    svg.write('</defs>\n</svg>\n')
print(len(countries), 'countries')
