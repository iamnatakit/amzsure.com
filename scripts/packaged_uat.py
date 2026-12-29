#!/usr/bin/env python3
"""HTTP UAT of extracted demo release on isolated loopback staging only."""
import argparse, http.client, json, pathlib, re
from html.parser import HTMLParser
from http.cookies import SimpleCookie
from urllib.parse import urlencode

class Forms(HTMLParser):
    def __init__(self,html):
        super().__init__(); self.forms=[]; self.form=None
        self.select=None; self.feed(html)
    def handle_starttag(self,tag,attrs):
        a=dict(attrs)
        if tag=="form":
            self.form={"action":a.get("action",""),"fields":{}, "options":{}}
            self.forms.append(self.form)
        elif self.form is not None:
            if tag=="input" and a.get("name"): self.form["fields"][a["name"]]=a.get("value","")
            elif tag=="select": self.select=a.get("name")
            elif tag=="option" and self.select and "value" in a:
                self.form["fields"].setdefault(self.select,a["value"])
                self.form["options"].setdefault(self.select,[]).append(a["value"])
    def handle_endtag(self,tag):
        if tag=="select": self.select=None
        if tag=="form": self.form=None; self.select=None
    def at(self,action):
        return next(f for f in self.forms if f["action"]==action)["fields"]

class Browser:
    def __init__(self,port):
        self.port=port; self.cookies={}
    def request(self,path,data=None,tls=True,host=None):
        headers={"Connection":"close"}
        if tls: headers["X-Forwarded-Proto"]="https"
        if host: headers["Host"]=host
        if self.cookies: headers["Cookie"]="; ".join(k+"="+v for k,v in self.cookies.items())
        if data is not None: headers["Content-Type"]="application/x-www-form-urlencoded"
        connection=http.client.HTTPConnection("127.0.0.1",self.port,timeout=15)
        try:
            connection.request("POST" if data is not None else "GET",path,headers=headers,body=urlencode(data) if data is not None else None)
            response=connection.getresponse()
            for k,v in response.getheaders():
                if k.lower()=="set-cookie":
                    cookie=SimpleCookie();cookie.load(v)
                    for name,m in cookie.items():
                        if m["max-age"]=="0": self.cookies.pop(name,None)
                        else: self.cookies[name]=m.coded_value
            return response.status,response.read().decode("utf-8",errors="replace"),dict((k.lower(),v) for k,v in response.getheaders())
        finally: connection.close()

p=argparse.ArgumentParser(description=__doc__)
p.add_argument("--port",type=int,default=8080)
p.add_argument("--credentials",type=pathlib.Path,required=True)
p.add_argument("--output",type=pathlib.Path,required=True)
a=p.parse_args()
credentials=json.loads(a.credentials.read_text())
results=[]; active="setup"
def check(label,condition):
    global active
    active=label
    results.append({"id":label,"status":"PASS" if condition else "FAIL"})
    print(label+": "+results[-1]["status"],flush=True)
    if not condition: raise AssertionError(label)
def get(browser,path,label,expected=200):
    global active
    active=label
    status,body,headers=browser.request(path)
    check(label,status==expected)
    return body,headers
def post(browser,path,fields,label,expected=302):
    global active
    active=label
    status,body,headers=browser.request(path,fields)
    check(label,status==expected)
    return body,headers
def login(role):
    global active
    b=Browser(a.port)
    body,_=get(b,"/login",role+"_login_form")
    active=role+"_login_token"
    fields=Forms(body).at("")
    fields.update(_username="uat-"+role+"@example.test",_password=credentials[role])
    post(b,"/login",fields,role+"_login")
    portal,_=get(b,"/portal",role+"_portal")
    check(role+"_identity","UAT "+role.capitalize() in portal)
    return b,portal
try:
    b=Browser(a.port)
    get(b,"/health","health")
    _,headers=get(b,"/ready","readiness")
    check("security_headers",all(k in headers for k in ["content-security-policy","strict-transport-security","x-request-id"]))
    check("reject_plain_http",b.request("/health",tls=False)[0]==403)
    check("reject_unlisted_host",b.request("/health",host="invalid.example.test")[0]==421)
    get(b,"/marketplace","public_catalog")
    _,h=get(b,"/portal","anonymous_portal",302)
    check("anonymous_login_redirect","/login" in h.get("location",""))
    for path in ["/.env.local","/vendor/autoload.php","/config/services.yaml"]:
        check("private_path:"+path,b.request(path)[0] in (403,404))
    admin,_=login("admin")
    for path in ["/admin","/admin/catalog","/admin/network","/admin/promotions","/admin/learning","/admin/operations"]:
        get(admin,path,"admin:"+path)
    agent,portal=login("agent")
    check("owner_isolation_agent","UAT Agent Customer" in portal and "UAT Other Private Customer" not in portal)
    get(agent,"/admin/operations","agent_admin_forbidden",403)
    other,other_portal=login("other")
    check("owner_isolation_other","UAT Other Private Customer" in other_portal and "UAT Agent Customer" not in other_portal)
    viewer,_=login("viewer")
    post(viewer,"/portal/customers",{},"viewer_write_forbidden",403)
    manager,_=login("manager")
    get(manager,"/admin","manager_admin_forbidden",403)
    post(agent,"/portal/customers",{"_token":"invalid"},"csrf_rejected",403)
    active="customer_form"
    fields=Forms(portal).at("/portal/customers")
    fields.update(name="UAT HTTP Customer",interest="motor")
    post(agent,"/portal/customers",fields,"create_customer")
    portal,_=get(agent,"/portal","customer_reload")
    check("customer_persisted","UAT HTTP Customer" in portal)
    active="quote_form"
    fields=Forms(portal).at("/portal/quotes")
    fields.update(product="motor",plan="horizon")
    post(agent,"/portal/quotes",fields,"create_quote")
    portal,_=get(agent,"/portal","quote_reload")
    check("quote_draft","DRAFT" in portal)
    active="quote_submit_form"
    form=next(f for f in Forms(portal).forms if re.fullmatch(r"/portal/quotes/\d+/submit",f["action"]))
    post(agent,form["action"],form["fields"],"submit_demo_quote")
    portal,_=get(agent,"/portal","submitted_reload")
    check("demo_quote_persisted","DEMO_SUBMITTED" in portal and "DEMO_PENDING" in portal)
    for path in ["/portal/crm","/portal/orders","/portal/service","/portal/agents","/portal/finance","/portal/learning","/portal/marketing","/portal/privacy","/portal/ai"]:
        get(agent,path,"agent:"+path)
except Exception:
    if not results or results[-1]["status"]!="FAIL":
        results.append({"id":active,"status":"FAIL"})
        print(active+": FAIL",flush=True)
finally:
    a.output.parent.mkdir(parents=True,exist_ok=True)
    a.output.write_text(json.dumps({"target":"isolated extracted demo package","checks":results,"passed":sum(x["status"]=="PASS" for x in results),"failed":sum(x["status"]=="FAIL" for x in results),"operator_plesk_uat":"PENDING"},indent=2)+"\n")
if any(x["status"]=="FAIL" for x in results): raise SystemExit(1)
