#!/usr/bin/env python3
"""Email the owner when a match has no result long after kick-off.

Runs on its own timer, separate from the sync, so it still works if the sync is failing.
A match is late 4 hours after kick-off unless it is postponed or called off. Each late
match is reported once, then again every 24 hours while it is still missing.
"""
import argparse,sqlite3,subprocess
from datetime import datetime,timezone
from email.message import EmailMessage
from zoneinfo import ZoneInfo
from daily_summary import DB,TO,FROM

LATE_HOURS=4
REPEAT_HOURS=24

def late_matches(db):
 # Only the last 30 days, so very old rows can never start an email.
 return db.execute("""SELECT id,home,away,kickoff_utc FROM fixtures
  WHERE julianday(kickoff_utc)<=julianday('now',?) AND julianday(kickoff_utc)>julianday('now','-30 days')
  AND COALESCE(status,'NS') NOT IN ('PST','CANC','ABD','AWD','WO')
  AND (COALESCE(status,'NS') NOT IN ('FT','AET','PEN') OR home_score IS NULL OR away_score IS NULL)
  ORDER BY julianday(kickoff_utc),id""",(f'-{LATE_HOURS} hours',)).fetchall()

def unsent(db,rows):
 q="SELECT 1 FROM sync_meta WHERE key=? AND julianday(updated_at)>julianday('now',?)"
 return [r for r in rows if not db.execute(q,(f'results_alert:{r[0]}',f'-{REPEAT_HOURS} hours')).fetchone()]

def message(db,rows):
 uk=lambda k:datetime.fromisoformat(k.replace('Z','+00:00')).replace(tzinfo=timezone.utc).astimezone(ZoneInfo('Europe/London')).strftime('%a %d %b %H:%M')
 checked=db.execute("SELECT value FROM sync_meta WHERE key='results_checked'").fetchone()
 msg=EmailMessage();msg['From']=FROM;msg['To']=TO
 msg['Subject']=f"PredictionComp: {len(rows)} result{'' if len(rows)==1 else 's'} late"
 lines=[f'No result more than {LATE_HOURS} hours after kick-off (UK time):','']
 lines+=[f'- {home} v {away}, {uk(ko)}' for _,home,away,ko in rows]
 lines+=['','Last results check: '+(checked[0] if checked else 'never'),
  'If a match was postponed, it needs marking as postponed.','https://predictioncomp.com/']
 msg.set_content('\n'.join(lines)+'\n')
 return msg

def main():
 ap=argparse.ArgumentParser();ap.add_argument('--db',default=DB);ap.add_argument('--dry-run',action='store_true',help='print the email instead of sending')
 args=ap.parse_args()
 db=sqlite3.connect(args.db,timeout=30)
 rows=unsent(db,late_matches(db))
 if not rows: print('no new late results');return
 msg=message(db,rows)
 if args.dry_run: print(msg);return
 subprocess.run(['/usr/sbin/sendmail','-t','-oi'],input=msg.as_bytes(),check=True,timeout=30)
 db.executemany("INSERT INTO sync_meta(key,value) VALUES(?,'sent') ON CONFLICT(key) DO UPDATE SET value='sent',updated_at=CURRENT_TIMESTAMP",[(f'results_alert:{r[0]}',) for r in rows]);db.commit()
 print('late_results_alert_sent',len(rows))

if __name__=='__main__':main()
