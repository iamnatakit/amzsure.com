#!/usr/bin/env python3
"""HTTP UAT of extracted demo release on isolated loopback staging only."""
import argparse, base64, struct, hashlib, hmac, http.client, json, os, pathlib, re, secrets, time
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
    def request(self,path,data=None,tls=True,host=None,raw=None,extra_headers=None):
        headers={"Connection":"close"}
        if tls: headers["X-Forwarded-Proto"]="https"
        if host: headers["Host"]=host
        if self.cookies: headers["Cookie"]="; ".join(k+"="+v for k,v in self.cookies.items())
        if data is not None: headers["Content-Type"]="application/x-www-form-urlencoded"
        if extra_headers: headers.update(extra_headers)
        connection=http.client.HTTPConnection("127.0.0.1",self.port,timeout=15)
        try:
            connection.request("POST" if data is not None or raw is not None else "GET",path,headers=headers,body=raw if raw is not None else (urlencode(data) if data is not None else None))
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
    if status!=expected: print(f"{label}: expected HTTP {expected}, actual {status}",flush=True)
    check(label,status==expected)
    return body,headers
def post(browser,path,fields,label,expected=302):
    global active
    active=label
    status,body,headers=browser.request(path,fields)
    if status!=expected: print(f"{label}: expected HTTP {expected}, actual {status}",flush=True)
    check(label,status==expected)
    return body,headers
def login(role,label=None):
    global active
    label=label or role
    b=Browser(a.port)
    body,_=get(b,"/login",label+"_login_form")
    active=label+"_login_token"
    fields=Forms(body).at("")
    fields.update(_username="uat-"+role+"@example.test",_password=credentials[role])
    post(b,"/login",fields,label+"_login")
    portal,_=get(b,"/portal",label+"_portal")
    check(label+"_identity","UAT "+role.capitalize() in portal)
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
    get(agent,"/admin/security-monitor","security_monitor_agent_denied",403)
    page,h=get(admin,"/admin/security-monitor","security_monitor_admin")
    check("security_monitor_no_store","no-store" in h.get("cache-control","") and "DEMO_ONLY" in page)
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
    orders,_=get(agent,"/portal/orders","document_orders")
    order_path=re.search(r'href="(/portal/orders/\d+)"',orders).group(1)
    page,_=get(agent,order_path,"document_order_form")
    upload_path=order_path+"/documents"
    token=Forms(page).at(upload_path)["_token"]
    def upload_document(filename,content,label):
        boundary="amzsure-"+secrets.token_hex(12)
        raw=("--"+boundary+"\r\nContent-Disposition: form-data; name=\"_token\"\r\n\r\n"+token+"\r\n--"+boundary+"\r\nContent-Disposition: form-data; name=\"document\"; filename=\""+filename+"\"\r\nContent-Type: application/pdf\r\n\r\n").encode()+content+("\r\n--"+boundary+"--\r\n").encode()
        status,_,_=agent.request(upload_path,raw=raw,extra_headers={"Content-Type":"multipart/form-data; boundary="+boundary})
        check(label,status==302)
    upload_document("synthetic.pdf",b"%PDF-1.4\n% Synthetic UAT document\n%%EOF\n","document_upload")
    page,_=get(agent,order_path,"document_reload")
    check("document_encryption_and_demo_status","gcm1" in page and "DEMO_CHECKED" in page)
    doc_path=re.search(r'href="(/portal/documents/\d+/download)"',page).group(1)
    content,h=get(agent,doc_path,"document_download")
    check("document_download_integrity","Synthetic UAT document" in content and "attachment" in h.get("content-disposition","") and "no-store" in h.get("cache-control",""))
    get(other,doc_path,"document_other_owner_denied",404)
    upload_document("rejected.pdf",b"%PDF-1.4\nEICAR-STANDARD-ANTIVIRUS-TEST-FILE\n%%EOF\n","document_marker_rejected")
    page,_=get(agent,order_path,"document_rejected_reload")
    check("document_rejected_not_listed","rejected.pdf" not in page and "synthetic.pdf" in page)
    sandbox,_=get(agent,"/portal/provider-sandbox","sandbox_workspace")
    check("sandbox_three_providers",all(x in sandbox for x in ["Horizon Demo","Lumina Demo","Atlas Demo"]))
    active="sandbox_catalog_link"
    link=re.search(r'href="(/portal/catalog-quote/\d+)"',sandbox).group(1)
    page,_=get(agent,link,"sandbox_catalog_quote")
    fields=Forms(page).at("")
    _,h=post(agent,link,fields,"sandbox_create_catalog_quote")
    quote_path=h.get("location","")
    check("sandbox_quote_path",bool(re.fullmatch(r"/portal/quotation/\d+",quote_path)))
    page,_=get(agent,quote_path,"sandbox_quote_detail")
    active="sandbox_submit_form"
    form=next(f for f in Forms(page).forms if re.fullmatch(r"/portal/quotes/\d+/submit",f["action"]))
    post(agent,form["action"],form["fields"],"sandbox_create_sales_order")
    page,_=get(agent,"/portal/provider-sandbox","sandbox_queue_form")
    fields=Forms(page).at("/portal/provider-sandbox/queue")
    fields.update(scenario="SUCCESS")
    post(agent,"/portal/provider-sandbox/queue",fields,"sandbox_queue")
    post(agent,"/portal/provider-sandbox/queue",fields,"sandbox_queue_idempotent")
    page,_=get(admin,"/portal/provider-sandbox","sandbox_admin_workspace")
    fields=Forms(page).at("/admin/provider-sandbox/dispatch")
    post(admin,"/admin/provider-sandbox/dispatch",fields,"sandbox_dispatch")
    page,_=get(agent,"/portal/provider-sandbox","sandbox_dispatch_reload")
    check("sandbox_awaiting_webhook","AWAITING_WEBHOOK" in page)
    active="sandbox_reference"
    ref=re.search(r"SBOX-[A-F0-9]{32}",page).group()
    provider=re.search(r"(HORIZON|LUMINA|ATLAS) · (?:HORIZON|LUMINA|ATLAS)-MOTOR-V1",page).group(1)
    check("sandbox_one_reference",page.count(ref)==1)
    other_page,_=get(other,"/portal/provider-sandbox","sandbox_other_workspace")
    check("sandbox_owner_isolation",ref not in other_page)
    post(agent,"/admin/provider-sandbox/dispatch",{},"sandbox_agent_dispatch_denied",403)
    payload=json.dumps({"event_id":"EVT-"+hashlib.sha256((ref+":ACCEPTED").encode()).hexdigest()[:32].upper(),"provider":provider,"reference":ref,"status":"ACCEPTED"},separators=(",",":"))
    ts=str(int(time.time()))
    secret=os.environ["APP_SANDBOX_WEBHOOK_SECRET"]
    signature=hmac.new(secret.encode(),(ts+"."+payload).encode(),hashlib.sha256).hexdigest()
    http_headers={"Content-Type":"application/json","X-Sandbox-Timestamp":ts,"X-Sandbox-Signature":"0"*64}
    status,_,_=b.request("/webhooks/sandbox/insurance",raw=payload,extra_headers=http_headers)
    check("sandbox_bad_signature_denied",status==401)
    http_headers["X-Sandbox-Signature"]=signature
    status,response,_=b.request("/webhooks/sandbox/insurance",raw=payload,extra_headers=http_headers)
    check("sandbox_signed_webhook",status==200 and json.loads(response)["status"]=="APPLIED")
    status,response,_=b.request("/webhooks/sandbox/insurance",raw=payload,extra_headers=http_headers)
    check("sandbox_webhook_replay",status==200 and json.loads(response)["status"]=="DUPLICATE")
    page,_=get(admin,"/portal/provider-sandbox","sandbox_admin_reload")
    active="sandbox_reconcile_form"
    form=next(f for f in Forms(page).forms if re.fullmatch(r"/admin/provider-sandbox/\d+/reconcile",f["action"]))
    post(admin,form["action"],form["fields"],"sandbox_reconcile")
    page,_=get(agent,"/portal/provider-sandbox","sandbox_final_reload")
    check("sandbox_accepted_match","ACCEPTED" in page and "MATCH" in page)
    # Rotate the isolated viewer password last, after all existing business checks.
    second_viewer,_=login("viewer","password_change_second_viewer")
    page,h=get(viewer,"/portal/security","password_change_form")
    check("password_change_no_store","no-store" in h.get("cache-control",""))
    post(viewer,"/portal/security",{},"password_change_csrf_denied",403)
    fields=Forms(page).at("/portal/security")
    new_password=secrets.token_hex(24)
    fields.update(current_password="wrong-password",new_password=new_password,confirm_password=new_password)
    post(viewer,"/portal/security",fields,"password_change_wrong_current",422)
    fields.update(current_password=credentials["viewer"])
    post(viewer,"/portal/security",fields,"password_change_success")
    get(viewer,"/portal","password_change_current_session_revoked",302)
    get(second_viewer,"/portal","password_change_other_session_revoked",302)
    old=Browser(a.port)
    page,_=get(old,"/login","password_change_old_login_form")
    old_fields=Forms(page).at("")
    old_fields.update(_username="uat-viewer@example.test",_password=credentials["viewer"])
    post(old,"/login",old_fields,"password_change_old_login_rejected")
    get(old,"/portal","password_change_old_password_denied",302)
    credentials["viewer"]=new_password
    login("viewer","password_change_new_password")
    # MFA opt-in on the isolated admin after all existing business cases.
    page,_=get(admin,"/portal/security/mfa","mfa_setup_form")
    fields=Forms(page).at("/portal/security/mfa")
    fields.update(current_password=credentials["admin"],acknowledge="1")
    post(admin,"/portal/security/mfa",fields,"mfa_setup_start",303)
    page,h=get(admin,"/portal/security/mfa","mfa_setup_key")
    check("mfa_setup_no_store","no-store" in h.get("cache-control",""))
    key=base64.b32decode(re.search(r'id="mfa-secret">([A-Z2-7]{32})<',page).group(1))
    def otp(step):
        mac=hmac.new(key,struct.pack(">Q",step),hashlib.sha1).digest()
        offset=mac[-1]&15
        return "%06d"%((struct.unpack(">I",mac[offset:offset+4])[0]&0x7fffffff)%1000000)
    step=int(time.time())//30
    fields=Forms(page).at("/portal/security/mfa")
    fields["code"]=otp(step)
    page,h=post(admin,"/portal/security/mfa",fields,"mfa_setup_confirm",200)
    check("mfa_setup_codes_no_store","no-store" in h.get("cache-control",""))
    recovery_codes=re.findall(r'<li><code>([A-F0-9]{8}(?:-[A-F0-9]{8}){3})</code></li>',page)
    check("mfa_setup_recovery_codes",len(recovery_codes)==10 and len(set(recovery_codes))==10)
    get(admin,"/portal","mfa_setup_logout",302)
    def password_login(label,role="admin"):
        browser=Browser(a.port)
        page,_=get(browser,"/login",label+"_form")
        fields=Forms(page).at("")
        fields.update(_username="uat-"+role+"@example.test",_password=credentials[role])
        post(browser,"/login",fields,label+"_password")
        return browser
    admin=password_login("mfa_login")
    _,h=get(admin,"/admin","mfa_admin_gate",303)
    check("mfa_gate_redirect",h.get("location")=="/portal/mfa/challenge")
    post(admin,"/admin/accounts",{},"mfa_admin_write_gate",303)
    post(admin,"/portal/mfa/challenge",{},"mfa_csrf_denied",403)
    page,_=get(admin,"/portal/mfa/challenge","mfa_challenge_form")
    fields=Forms(page).at("/portal/mfa/challenge")
    fields["code"]=otp(step)
    post(admin,"/portal/mfa/challenge",fields,"mfa_enrollment_code_replay_denied",422)
    fields["code"]=otp(step+1)
    post(admin,"/portal/mfa/challenge",fields,"mfa_challenge_success",303)
    get(admin,"/admin","mfa_admin_access")
    replay=password_login("mfa_second_login")
    page,_=get(replay,"/portal/mfa/challenge","mfa_second_challenge")
    fields=Forms(page).at("/portal/mfa/challenge")
    fields["code"]=otp(step+1)
    post(replay,"/portal/mfa/challenge",fields,"mfa_cross_session_replay_denied",422)
    get(replay,"/portal","mfa_second_session_still_blocked",303)
    # Independent account keeps the original admin MFA regression and recovery within rate budgets.
    page,_=get(other,"/portal/security/mfa","recovery_other_enroll")
    fields=Forms(page).at("/portal/security/mfa")
    fields.update(current_password=credentials["other"],acknowledge="1")
    post(other,"/portal/security/mfa",fields,"recovery_other_enroll_start",303)
    page,_=get(other,"/portal/security/mfa","recovery_other_key")
    key=base64.b32decode(re.search(r'id="mfa-secret">([A-Z2-7]{32})<',page).group(1))
    other_step=int(time.time())//30
    fields=Forms(page).at("/portal/security/mfa")
    fields["code"]=otp(other_step)
    page,_=post(other,"/portal/security/mfa",fields,"recovery_other_enroll_confirm",200)
    recovery_codes=re.findall(r'<li><code>([A-F0-9]{8}(?:-[A-F0-9]{8}){3})</code></li>',page)
    check("recovery_other_codes",len(recovery_codes)==10)
    old_other=password_login("recovery_old_login","other")
    page,_=get(old_other,"/portal/mfa/challenge","recovery_old_challenge")
    fields=Forms(page).at("/portal/mfa/challenge")
    fields["code"]=otp(other_step+1)
    post(old_other,"/portal/mfa/challenge",fields,"recovery_old_totp",303)
    get(old_other,"/portal","recovery_old_portal")
    recover=password_login("recovery_login","other")
    page,_=get(recover,"/portal/mfa/challenge","recovery_challenge")
    fields=next(f["fields"] for f in Forms(page).forms if f["fields"].get("method")=="recovery")
    fields["recovery_code"]=recovery_codes[0]
    _,h=post(recover,"/portal/mfa/challenge",fields,"recovery_code_accept",303)
    check("recovery_redirect",h.get("location")=="/portal/security/mfa/recover")
    _,h=get(recover,"/portal","recovery_portal_blocked",303)
    check("recovery_portal_redirect",h.get("location")=="/portal/security/mfa/recover")
    post(recover,"/portal/security",{},"recovery_write_blocked",303)
    get(recover,"/portal/security/mfa/codes","recovery_regeneration_blocked",303)
    replay2=password_login("recovery_replay_login","other")
    page,_=get(replay2,"/portal/mfa/challenge","recovery_replay_form")
    fields=next(f["fields"] for f in Forms(page).forms if f["fields"].get("method")=="recovery")
    fields["recovery_code"]=recovery_codes[0]
    post(replay2,"/portal/mfa/challenge",fields,"recovery_cross_session_replay",422)
    page,_=get(recover,"/portal/security/mfa/recover","recovery_setup")
    fields=Forms(page).at("/portal/security/mfa/recover")
    fields.update(current_password=credentials["other"],acknowledge="1")
    post(recover,"/portal/security/mfa/recover",fields,"recovery_setup_start",303)
    page,_=get(recover,"/portal/security/mfa/recover","recovery_setup_key")
    key=base64.b32decode(re.search(r'id="mfa-secret">([A-Z2-7]{32})<',page).group(1))
    new_step=int(time.time())//30
    fields=Forms(page).at("/portal/security/mfa/recover")
    fields["code"]=otp(new_step)
    page,_=post(recover,"/portal/security/mfa/recover",fields,"recovery_confirm",200)
    replacement=re.findall(r'<li><code>([A-F0-9]{8}(?:-[A-F0-9]{8}){3})</code></li>',page)
    check("recovery_new_codes",len(replacement)==10 and not set(replacement)&set(recovery_codes))
    get(old_other,"/portal","recovery_old_session_revoked",302)
    get(recover,"/portal","recovery_current_session_revoked",302)
    new_other=password_login("recovery_new_login","other")
    page,_=get(new_other,"/portal/mfa/challenge","recovery_new_challenge")
    fields=Forms(page).at("/portal/mfa/challenge")
    fields["code"]=otp(new_step+1)
    post(new_other,"/portal/mfa/challenge",fields,"recovery_new_totp",303)
    get(new_other,"/portal","recovery_new_portal_access")
    page,_=get(admin,"/admin/security-monitor","security_monitor_final")
    check("security_monitor_recovery_alert","RECOVERY_ACTIVITY" in page and "document.scan_test_rejected" in page)
except Exception as exc:
    # Report exception type only: no raw payload, cookies, credentials or trace.
    print(f'{active}: exception_type={type(exc).__name__}',flush=True)
    if not results or results[-1]["status"]!="FAIL":
        results.append({"id":active,"status":"FAIL","exception_type":type(exc).__name__})
        print(active+": FAIL",flush=True)
finally:
    a.output.parent.mkdir(parents=True,exist_ok=True)
    a.output.write_text(json.dumps({"target":"isolated extracted demo package","checks":results,"passed":sum(x["status"]=="PASS" for x in results),"failed":sum(x["status"]=="FAIL" for x in results),"operator_plesk_uat":"PENDING"},indent=2)+"\n")
if any(x["status"]=="FAIL" for x in results): raise SystemExit(1)
