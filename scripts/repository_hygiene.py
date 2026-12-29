#!/usr/bin/env python3
"""Small tracked-file deployment hygiene check; not a full SAST or secret scanner."""
import subprocess,pathlib,re,sys
files=subprocess.check_output(['git','ls-files','-z']).decode().split('\0')
for name in filter(None,files):
    p=pathlib.Path(name)
    if p.parts[0] in ('var','vendor') or p.name=='.env.local' or p.name.endswith(('.db','.sqlite','.sqlite3','.pem','.key','.gpg')) or re.match(r'^\.env\..+\.local$',p.name):
        raise SystemExit('Unexpected private/generated tracked file: '+name)
    if p.suffix in ('.php','.twig','.yaml','.yml','.json','.env','.md','.sh','.py') and p.name!='composer.lock':
        if re.search(r'-----BEGIN (?:RSA |EC |OPENSSH |DSA )?PRIVATE KEY-----',p.read_text(errors='ignore')):
            raise SystemExit('Private key marker in '+name)
print('Tracked-file hygiene PASS (limited check).')
