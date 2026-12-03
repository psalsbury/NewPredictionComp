"""ESPN Premier League scoreboard, shared by sync_competition.py (results) and live_scores.py (live scores).

ESPN serves the same scoreboard JSON from more than one host. site.api.espn.com started answering every
request with 403 Forbidden on 2 Dec 2026, while site.web.api.espn.com kept working. Each host is tried in
turn, so one host going down no longer stops results; only if every host fails is the error raised.
"""
import json, urllib.error, urllib.parse, urllib.request

HOSTS = ('site.web.api.espn.com', 'site.api.espn.com')
PATH = '/apis/site/v2/sports/soccer/eng.1/scoreboard'


def scoreboard(date, user_agent='PredictionComp results', timeout=20):
    """Scoreboard JSON for one UTC date ('YYYY-MM-DD'). Raises the last error if every host fails."""
    query = urllib.parse.urlencode({'dates': date.replace('-', ''), 'limit': 100})
    errors = []
    for host in HOSTS:
        request = urllib.request.Request(f'https://{host}{PATH}?{query}', headers={'User-Agent': user_agent})
        try:
            with urllib.request.urlopen(request, timeout=timeout) as response:
                data = json.load(response)
            if isinstance(data, dict) and 'events' in data:
                return data
            errors.append(f'{host}: no events key')
        except (OSError, ValueError) as exc:  # HTTPError/URLError are OSErrors
            errors.append(f'{host}: {exc}')
    raise OSError('all ESPN hosts failed: ' + '; '.join(errors))
