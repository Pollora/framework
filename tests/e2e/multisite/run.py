"""WordPress multisite browser regression check contributed by Brent Passmore (@bpmore)."""
import json
import os
from pathlib import Path
import re
import secrets
import shutil
import subprocess
import sys
import tempfile
import time

from bench import HERE, configure, launch

STABLE_TAG = re.compile(r'v([0-9]+)\.([0-9]+)\.([0-9]+)')


def skeleton_revision(checkout):
    """Select a stable release tag; an explicit tag makes a past run reproducible."""
    ref = os.environ.get('POLLORA_SKELETON_REF', '').strip()
    if not ref:
        tags = subprocess.check_output(['git', '-C', checkout, 'tag', '--list'], text=True).splitlines()
        releases = [(tuple(map(int, match.groups())), tag) for tag in tags
                    if (match := STABLE_TAG.fullmatch(tag))]
        if not releases:
            raise RuntimeError('No stable skeleton tags; fetch tags before running')
        ref = max(releases)[1]
    if not STABLE_TAG.fullmatch(ref):
        raise ValueError('POLLORA_SKELETON_REF must be a stable release tag such as v13.50.1')
    rev = subprocess.check_output(
        ['git', '-C', checkout, 'rev-parse', '--verify', 'refs/tags/'+ref+'^{commit}'], text=True).strip()
    return ref, rev


def prepare(root, checkout, framework):
    """Export only tracked files at the resolved tag, never the working tree or .env."""
    tag, rev = skeleton_revision(checkout)
    app = root / 'clean'
    app.mkdir()
    archive = root / 'source.tar'
    subprocess.run(['git', '-C', checkout, 'archive', '-o', archive, rev], check=True)
    subprocess.run(['tar', 'xf', archive, '-C', app], check=True)
    if (app/'.env').exists() or (app/'vendor').exists():
        raise RuntimeError('Expected a clean skeleton')
    # Mirror the framework CI's local-path override. Export committed code only,
    # so local .env, credentials and untracked files cannot enter the sample.
    package = root / 'framework'
    package.mkdir()
    framework_rev = subprocess.check_output(['git', '-C', framework, 'rev-parse', 'HEAD'], text=True).strip()
    package_archive = root / 'framework.tar'
    subprocess.run(['git', '-C', framework, 'archive', '-o', package_archive, framework_rev], check=True)
    subprocess.run(['tar', 'xf', package_archive, '-C', package], check=True)
    manifest = app / 'composer.json'
    data = json.loads(manifest.read_text())
    data['repositories'].insert(0, {'type': 'path', 'url': str(package),
        'options': {'symlink': False, 'versions': {'pollora/framework': '13.999.0'}}})
    data['require']['pollora/framework'] = '13.999.0'
    manifest.write_text(json.dumps(data, indent=4) + '\n')
    subprocess.run(['composer', 'update', 'pollora/framework', 'laravel/framework',
                    '--with-all-dependencies', '--prefer-dist', '--no-interaction',
                    '--no-scripts', '--no-progress'], cwd=app, check=True)
    print('Framework checkout', framework_rev, flush=True)
    configure(root)
    (root/'.pollora-bench').touch()
    print('Pollora skeleton', tag, rev, flush=True)
    packages = json.loads((app/'composer.lock').read_text())['packages']
    for lib in packages:
        if lib['name'] in ('pollora/framework','laravel/framework','johnpbloch/wordpress-core'):
            print(lib['name'], lib['version'], flush=True)


def run(root):
    """MySQL listens only on a private Unix socket, separate from other databases."""
    (root/'db').mkdir()
    args = ['mysqld', '--no-defaults', '--datadir='+str(root/'db'),
            '--log-error='+str(root/'mysql.log')]
    subprocess.run([*args, '--initialize-insecure'], check=True)
    db = subprocess.Popen([*args, '--socket='+str(root/'ms.sock'), '--skip-networking',
                           '--mysqlx=OFF', '--pid-file='+str(root/'mysql.pid'),
                           '--secure-file-priv=NULL', '--skip-log-bin'])
    try:
        for _ in range(300):
            if db.poll() is not None:
                raise RuntimeError('Cannot start test MySQL. Check the MySQL version and run as a normal user.')
            if 'ready for connections' in (root/'mysql.log').read_text():
                break
            time.sleep(.1)
        else:
            raise TimeoutError('Test MySQL did not start')
        passwords = json.dumps({u:secrets.token_urlsafe(30) for u in ('owner','manager')})
        for step in ('install','sites'):
            subprocess.run(['php','-d','sendmail_path=/usr/bin/false',HERE/'seed.php',step],
                           cwd=root/'clean',input=passwords,text=True,check=True)
        for host_only in (False, True):
            launch(root, HERE/'check.cjs', host_only, passwords)
    finally:
        db.terminate()
        db.wait(timeout=45)


if __name__ == '__main__':
    if len(sys.argv) != 3 or os.geteuid() == 0:
        sys.exit('Run as a regular user: python3 -B run.py /path/to/Pollora/pollora /path/to/Pollora/framework')
    os.umask(0o077)
    for exe in ['php','node','composer','mysqld','openssl','tar','git']:
        if not shutil.which(exe):
            sys.exit('Missing executable: '+exe)
    subprocess.run(['node','-e',"require('@playwright/test').chromium"],cwd=HERE,check=True)
    with tempfile.TemporaryDirectory(prefix='ms270-',dir='/tmp') as scratch:
        root = Path(scratch).resolve()
        prepare(root, Path(sys.argv[1]).resolve(), Path(sys.argv[2]).resolve())
        run(root)
    print('Both modes passed. Removed the disposable local instance.')
