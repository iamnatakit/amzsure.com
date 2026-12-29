#!/usr/bin/env python3
"""Verify the expected release checksum and safely extract into a new directory."""
import argparse, hashlib, pathlib, re, shutil, tarfile, tempfile
p=argparse.ArgumentParser(description=__doc__)
p.add_argument("archive",type=pathlib.Path)
p.add_argument("checksum",type=pathlib.Path)
p.add_argument("destination",type=pathlib.Path)
a=p.parse_args()
if a.destination.exists() or a.destination.is_symlink():
    raise SystemExit("Destination must not exist")
line=a.checksum.read_text().strip()
if not re.fullmatch(r"[a-f0-9]{64}  "+re.escape(a.archive.name),line):
    raise SystemExit("Invalid checksum manifest")
with a.archive.open("rb") as f:
    if hashlib.file_digest(f,"sha256").hexdigest()!=line.split()[0]:
        raise SystemExit("Checksum mismatch")
required={"composer.lock","vendor/autoload.php","public/index.php","deploy/prepare-staging.sh"}
tmp=pathlib.Path(tempfile.mkdtemp(prefix=".amzsure-release-",dir=a.destination.parent))
try:
    with tarfile.open(a.archive,"r:gz") as archive:
        members=archive.getmembers()
        seen=set()
        for m in members:
            path=pathlib.PurePosixPath(m.name)
            if path.is_absolute() or ".." in path.parts or not (m.isdir() or m.isfile()):
                raise ValueError("Unsafe archive member")
            if not path.parts:
                if not m.isdir(): raise ValueError("Invalid root")
                continue
            name=path.as_posix()
            if name in seen: raise ValueError("Duplicate archive path")
            seen.add(name)
            if path.parts[0] in {"var",".git",".github","tests","dist","evidence"} or (path.parts[0].startswith(".env") and (path.parts[0].endswith(".local") or path.parts[0] in {".env.test",".env.local.php"})):
                raise ValueError("Unexpected private or development artifact")
            if m.isfile(): required.discard(name)
        if required: raise ValueError("Missing required release files")
        archive.extractall(tmp,members=members,filter="data")
    if a.destination.exists() or a.destination.is_symlink(): raise ValueError("Destination exists")
    tmp.rename(a.destination)
except BaseException:
    shutil.rmtree(tmp,ignore_errors=True)
    raise
print("Release checksum and safe extraction PASS.")
