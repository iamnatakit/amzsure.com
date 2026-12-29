#!/usr/bin/env python3
"""Small synthetic staging smoke/load measurement, not a capacity or SLA rating."""
import argparse, concurrent.futures, json, math, statistics, time, urllib.request, urllib.error
p=argparse.ArgumentParser(); p.add_argument('--base',default='http://127.0.0.1:8080'); p.add_argument('--requests',type=int,default=120); p.add_argument('--workers',type=int,default=8);p.add_argument('--max-p95-ms',type=float,default=2000);p.add_argument('--output',default='benchmark.json'); a=p.parse_args()
assert 1<=a.requests<=5000 and 1<=a.workers<=32
paths=['/health','/','/marketplace','/ready']
def one(i):
    start=time.perf_counter()
    try:
        req=urllib.request.Request(a.base+paths[i%len(paths)],headers={'X-Forwarded-Proto':'https'})
        with urllib.request.urlopen(req,timeout=10) as r:
            r.read(); status=r.status; identified=bool(r.headers.get('X-Request-ID'))
    except urllib.error.HTTPError as e: status=e.code;identified=False
    except Exception: status=0;identified=False
    return (time.perf_counter()-start)*1000,status,identified
t=time.perf_counter()
with concurrent.futures.ThreadPoolExecutor(max_workers=a.workers) as pool: rows=list(pool.map(one,range(a.requests)))
elapsed=time.perf_counter()-t; times=sorted(r[0] for r in rows); failures=sum(r[1]!=200 or not r[2] for r in rows);p95=times[max(0,math.ceil(len(times)*.95)-1)]
result={'requests':a.requests,'workers':a.workers,'success':a.requests-failures,'failed':failures,'p50_ms':round(statistics.median(times),2),'p95_ms':round(p95,2),'max_ms':round(max(times),2),'throughput_rps':round(a.requests/elapsed,2),'p95_threshold_ms':a.max_p95_ms,'scope':'synthetic GET routes on CI staging; not production capacity'}
with open(a.output,'w') as f:json.dump(result,f,indent=2)
print(json.dumps(result))
raise SystemExit(0 if failures==0 and p95<=a.max_p95_ms else 1)
