"""Trasforma un export GeoJSON di overpass-turbo nei sentieri compatti usati dall'app.

Uso: python3 tools/build_trails.py maps/sentieri-baldo.geojson maps/sentieri-baldo.json N S W E

N S W E sono i bordi della carta (gli stessi di MAP_PACKS in index.html).
Le coordinate in uscita sono già nello spazio della carta (0-1000, Web Mercator),
semplificate e arrotondate, così il file resta leggero.
"""
import json
import math
import sys

CLASS_OF = {'path': 'p', 'footway': 'p', 'steps': 'p', 'bridleway': 'p', 'track': 't'}


def merc_y(lat):
    return math.log(math.tan(math.pi / 4 + math.radians(lat) / 2))


def make_projection(n, s, w, e):
    yn, ys = merc_y(n), merc_y(s)

    def proj(lon, lat):
        return ((lon - w) / (e - w) * 1000, (yn - merc_y(lat)) / (yn - ys) * 1000)
    return proj


def simplify(pts, tol):
    """Douglas-Peucker."""
    if len(pts) < 3:
        return pts
    (x1, y1), (x2, y2) = pts[0], pts[-1]
    dx, dy = x2 - x1, y2 - y1
    L = math.hypot(dx, dy) or 1e-9
    imax, dmax = 0, -1
    for i in range(1, len(pts) - 1):
        d = abs(dy * pts[i][0] - dx * pts[i][1] + x2 * y1 - y2 * x1) / L
        if d > dmax:
            imax, dmax = i, d
    if dmax <= tol:
        return [pts[0], pts[-1]]
    return simplify(pts[:imax + 1], tol)[:-1] + simplify(pts[imax:], tol)


def clip_runs(pts, m=8):
    """Divide la linea nei tratti dentro la carta (con un piccolo margine)."""
    runs, cur = [], []
    for x, y in pts:
        if -m <= x <= 1000 + m and -m <= y <= 1000 + m:
            cur.append((x, y))
        else:
            if len(cur) > 1:
                runs.append(cur)
            cur = []
    if len(cur) > 1:
        runs.append(cur)
    return runs


def path_d(run):
    return 'M' + 'L'.join(f'{x:.1f} {y:.1f}' for x, y in run)


def length(run):
    return sum(math.dist(run[i], run[i + 1]) for i in range(len(run) - 1))


def main(src, dst, n, s, w, e):
    proj = make_projection(n, s, w, e)
    feats = json.load(open(src))['features']
    out = {'p': [], 't': [], 'c': []}          # sentieri, carrarecce, sentieri segnati
    by_ref = {}                                 # numero del sentiero -> tratti
    for f in feats:
        g, pr = f['geometry'], f['properties']
        if g['type'] != 'LineString' or not str(pr.get('@id', '')).startswith('way/'):
            continue
        rels = [r['reltags'] for r in pr.get('@relations', []) or []
                if r.get('reltags', {}).get('route') == 'hiking' and r['reltags'].get('state') != 'proposed']
        cls = 'c' if rels else CLASS_OF.get(pr.get('highway'))
        if not cls:
            continue
        for run in clip_runs([proj(*c) for c in g['coordinates']]):
            run = simplify(run, 0.35)
            out[cls].append(path_d(run))
            for r in rels:
                ref = (r.get('ref') or '').strip()
                if ref:
                    by_ref.setdefault(ref, []).append(run)

    # Etichette con il numero: una ogni ~1,1 km lungo ogni sentiero, senza affollarle
    labels, placed = [], []
    step = 110
    for ref, runs in sorted(by_ref.items(), key=lambda kv: -sum(length(r) for r in kv[1])):
        mine = []
        for run in sorted(runs, key=length, reverse=True):
            acc = step * 0.5
            for i in range(len(run) - 1):
                (x1, y1), (x2, y2) = run[i], run[i + 1]
                seg = math.dist((x1, y1), (x2, y2))
                while acc <= seg:
                    t = acc / seg
                    x, y = x1 + (x2 - x1) * t, y1 + (y2 - y1) * t
                    if 20 < x < 980 and 20 < y < 980 \
                            and all(math.dist((x, y), q) > step * 0.8 for q in mine) \
                            and all(math.dist((x, y), q) > 28 for q in placed):
                        labels.append([round(x, 1), round(y, 1), ref])
                        mine.append((x, y))
                        placed.append((x, y))
                    acc += step
                acc -= seg
    out['l'] = labels
    json.dump(out, open(dst, 'w'), separators=(',', ':'))
    print(dst, {k: len(v) for k, v in out.items()})


if __name__ == '__main__':
    a = sys.argv
    main(a[1], a[2], *map(float, a[3:7]))
