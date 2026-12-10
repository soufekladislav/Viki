from pathlib import Path
import re, subprocess, tempfile
for name in ['index.html','account.html']:
    a=Path('public/admin')/name;b=Path('admin')/name
    assert a.read_bytes()==b.read_bytes()
    text=a.read_text()
    assert text.count('id="freshFeedbackDialog"')==1
    assert text.count('id="freshFeedbackOpen"')==1
    assert "textContent=String(value" in text
    assert "/api/v2/feedback" in text
    for script in re.findall(r'<script>(.*?)</script>',text,re.S):
        with tempfile.NamedTemporaryFile(suffix='.js',mode='w') as f:
            f.write(script);f.flush();subprocess.run(['node','--check',f.name],check=True)
