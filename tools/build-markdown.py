#!/usr/bin/env python3
"""Génère la version Markdown (articles/*.md) de chaque retour de terrain.

Servie aux agents IA qui demandent `Accept: text/markdown` (voir .htaccess)
et exposée par le serveur MCP (mcp.php). À relancer après chaque modification
d'un article :  python3 tools/build-markdown.py   (nécessite pandoc)
"""
import html, pathlib, re, subprocess

ROOT = pathlib.Path(__file__).resolve().parent.parent
BASE = "https://agilecorp.fr"

for src in sorted((ROOT / "articles").glob("*.html")):
    page = src.read_text(encoding="utf-8")
    title = html.unescape(re.search(r"<h1>(.*?)</h1>", page, re.S).group(1)).strip()
    desc_m = re.search(r'<meta name="description" content="(.*?)"', page)
    desc = html.unescape(desc_m.group(1)) if desc_m else ""
    tag = html.unescape(re.search(r'<div class="insight-tag">(.*?)</div>', page).group(1))
    meta = [html.unescape(re.sub(r"<.*?>", "", m)).strip()
            for m in re.findall(r"<span>(.*?)</span>",
                                re.search(r'<div class="article-meta">(.*?)</div>', page, re.S).group(1))]
    body = re.search(r'<article.*?</article>', page, re.S).group(0)
    body = re.sub(r'<a [^>]*class="article-back".*?</a>', "", body, flags=re.S)
    body = re.sub(r'<div class="article-header">.*?</div>\s*</div>', "", body, count=1, flags=re.S)
    md = subprocess.run(["pandoc", "-f", "html", "-t", "gfm-raw_html", "--wrap=none"],
                        input=body, capture_output=True, text=True, check=True).stdout
    md = md.replace("../index.html#contact", f"{BASE}/contact.html")
    md = re.sub(r"\(\.\./index\.html(#[\w-]+)?\)", lambda m: f"({BASE}/{m.group(1) or ''})", md)
    md = re.sub(r"\n{3,}", "\n\n", md).strip()
    url = f"{BASE}/articles/{src.name}"
    out = (f"---\ntitle: \"{title}\"\ndescription: \"{desc}\"\ncanonical: {url}\n"
           f"category: {tag}\n---\n\n# {title}\n\n"
           f"> Retour de terrain AgileCorp — {tag}. " + " · ".join(meta) + "\n"
           f"> Version HTML : {url}\n\n{md}\n\n---\n\n"
           f"Un projet similaire ? Contact : {BASE}/contact.html — alexandre@agilecorp.fr — +33 6 99 18 22 70\n")
    src.with_suffix(".md").write_text(out, encoding="utf-8")
    print("écrit", src.with_suffix(".md").relative_to(ROOT))
