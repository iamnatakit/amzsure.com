#!/usr/bin/env python3
"""Small synthetic staging smoke/load measurement, not a capacity or SLA rating."""
import argparse, collections, concurrent.futures, json, math, statistics, time, http.client, urllib.parse
p=argparse.ArgumentParser(); p.add_argument('--base',default='http://127.0.0.1:8080'); p.add_argument('--requests',type=int,default=120); p.add_argument('--workers',type=int,default=8);p.add_argument('--max-p95-ms',type=float,default=2000);p.add_argument('--output',default='benchmark.json'); a=p.parse_args()
assert 1<=a.requests<=5000 and 1<=a.workers<=32
paths=['/health','/','/marketplace','/ready']
target=urllib.parse.urlsplit(a.base)
assert target.scheme=="http" and target.hostname in ("127.0.0.1","localhost")
def one(i):
    start=time.perf_counter()
    c=http.client.HTTPConnection(target.hostname,target.port or 80,timeout=10)
    status=0; identified=False; error=None
    try:
        c.request("GET",paths[i%len(paths)],headers={"X-Forwarded-Proto":"https","Connection":"close"})
        r=c.getresponse()
        status=r.status;identified=bool(r.getheader("X-Request-ID"));r.read()
    except Exception as exc:
        error=type(exc).__name__
    finally:
        c.close()
    return (time.perf_counter()-start)*1000,status,identified,error
t=time.perf_counter()
    try:
        req=urllib.request.Request(a.base+paths[i%len(paths)],headers={'X-Forwarded-Proto':'https'})
        with urllib.request.urlopen(req,timeout=10) as r:
            r.read(); status=r.status; identified=bool(r.headers.get('X-Request-ID'))
    except urllib.error.HTTPError as e: status=e.code;identified=False
    except Exception: status=0;identified=False
    return (time.perf_counter()-start)*1000,status,identified
t=time.perf_counter()
with concurrent.futures.ThreadPoolExecutor(max_workers=a.workers) as pool: rows=list(pool.map(one,range(a.requests)))
elapsed=time.perf_counter()-t; times=sorted(r[0] for r in rows); failures=sum(r[1]!=200 or not r[2] or r[3] is not None for r in rows);p95=times[max(0,math.ceil(len(times)*.95)-1)]
result={'requests':a.requests,'workers':a.workers,'success':a.requests-failures,'failed':failures,'p50_ms':round(statistics.median(times),2),'p95_ms':round(p95,2),'max_ms':round(max(times),2),'throughput_rps':round(a.requests/elapsed,2),'p95_threshold_ms':a.max_p95_ms,'statuses':dict(collections.Counter(str(r[1]) for r in rows)),'errors':dict(collections.Counter(r[3] for r in rows if r[3])),'missing_request_ids':sum(not r[2] for r in rows),'scope':'synthetic GET routes on CI staging; not production capacity'}
with open(a.output,'w') as f:json.dump(result,f,indent=2)
print(json.dumps(result))
raise SystemExit(0 if failures==0 and p95<=a.max_p95_ms else 1)
