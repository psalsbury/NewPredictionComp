#!/usr/bin/env python3
"""Open the recap and Beat the bots pages once after points change, so the saved copies (inc/totals.php) are
ready before a visitor needs them. Runs after every sync (predictioncomp-sync.service) and does nothing when
points haven't changed."""
import os, sqlite3, urllib.request

DB = os.environ.get('PREDICTIONCOMP_DB', '/var/lib/predictioncomp/predictioncomp.sqlite')
SITE = os.environ.get('PREDICTIONCOMP_SITE', 'https://predictioncomp.com')
MARK = os.environ.get('PREDICTIONCOMP_WARM_MARK', '/var/cache/predictioncomp/warmed.txt')


def main():
    try:
        with sqlite3.connect(f'file:{DB}?mode=ro', uri=True, timeout=10) as c:
            v = str(c.execute("SELECT v FROM data_version WHERE name='points'").fetchone()[0])
            season = c.execute("""SELECT g.season FROM fixture_gameweeks g JOIN fixtures f ON f.id=g.fixture_id
                WHERE f.status IN ('FT','AET','PEN') ORDER BY g.season DESC LIMIT 1""").fetchone()[0]
    except (sqlite3.Error, TypeError):
        return
    if os.path.exists(MARK) and open(MARK).read().strip() == v:
        return
    for path in ('/recap', '/recap?period=month', '/recap?period=season', '/can-you-beat-the-bots',
                 f'/can-you-beat-the-bots?period=season:{season}', '/?table=season'):
        try:
            urllib.request.urlopen(urllib.request.Request(SITE + path, headers={'User-Agent': 'PredictionComp warm-up bot'}), timeout=60).read()
        except OSError as e:
            print('warm_pages', path, str(e)[:120])
    with open(MARK, 'w') as f:
        f.write(v)
    print('warmed pages for points version', v)


if __name__ == '__main__':
    main()
