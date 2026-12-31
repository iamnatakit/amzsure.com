#!/usr/bin/env python3
"""Synthetic protocol peer, NOT a ClamAV malware engine. No external network."""
import pathlib, socket, struct, subprocess, tempfile, threading

def exact(conn,n):
    out=b""
    while len(out)<n:
        part=conn.recv(n-len(out))
        if not part:
            raise AssertionError("truncated frame")
        out+=part
    return out

def run(reply,expected):
    payload=b"synthetic fixture "*5000
    with tempfile.TemporaryDirectory(prefix="amzsure-clamd-") as directory:
        path=str(pathlib.Path(directory)/"socket")
        with socket.socket(socket.AF_UNIX,socket.SOCK_STREAM) as server:
            server.bind(path); server.listen(1); server.settimeout(6)
            errors=[]
            def peer():
                try:
                    conn,_=server.accept()
                    with conn:
                        conn.settimeout(5)
                        assert exact(conn,10)==b"zINSTREAM\0"
                        content=b""
                        while True:
                            length=struct.unpack(">I",exact(conn,4))[0]
                            if length==0: break
                            assert 0<length<=65536
                            content+=exact(conn,length)
                        assert content==payload
                        conn.sendall(reply)
                except Exception as e:
                    errors.append(type(e).__name__)
            worker=threading.Thread(target=peer,daemon=True);worker.start()
            php=r'''
require "src/Service/DocumentScanException.php";
require "src/Service/DocumentScanner.php";
try {
    echo (new App\Service\DocumentScanner("clamd",$argv[1]))->scan(str_repeat("synthetic fixture ",5000));
} catch (App\Service\DocumentScanException $e) {echo $e->getMessage();}
'''
            result=subprocess.run(["php","-r",php,path],capture_output=True,text=True,timeout=15,check=True)
            worker.join(timeout=6)
            assert not worker.is_alive() and not errors
            assert result.stdout==expected, "unexpected scanner result"
    print("Synthetic clamd protocol: "+expected+" PASS")

run(b"stream: OK\0","CLAMD_CLEAN")
run(b"stream: Synthetic-Test FOUND\0","MALWARE_DETECTED")
run(b"stream: malformed ERROR\0","SCANNER_UNAVAILABLE")
