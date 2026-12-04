# -*- coding: utf-8 -*-
"""
Builds the web copy of the Agelgay project document from the Word file, so the
online page carries exactly the same words as the docx.

Run after build_project_document.py (and the Word step that fills the contents):
    python reports/project-document/build_web_copy.py
Output: reports/project-document/web/index.html
"""
import html
from pathlib import Path

from docx import Document
from docx.oxml.ns import qn
from docx.table import Table
from docx.text.paragraph import Paragraph

HERE = Path(__file__).resolve().parent
SRC = HERE / "Agelgay_Project_Proposal_Amharic.docx"
OUT = HERE / "web" / "index.html"

NAVY, ORANGE = "1F4E9A", "E87722"
doc = Document(str(SRC))
E = html.escape


def fill(cell):
    tcpr = cell._tc.find(qn("w:tcPr"))
    shd = None if tcpr is None else tcpr.find(qn("w:shd"))
    return None if shd is None else (shd.get(qn("w:fill")) or "").upper()


def color(run):
    c = run.font.color
    return str(c.rgb).upper() if c is not None and c.type is not None and c.rgb is not None else None


def cell_html(cell):
    return "<br>".join(E(p.text.strip()) for p in cell.paragraphs if p.text.strip())


def unique_cells(row):
    """python-docx repeats a merged cell once per grid column; keep each cell once."""
    seen, out = set(), []
    for c in row.cells:
        if id(c._tc) in seen:
            continue
        seen.add(id(c._tc))
        out.append(c)
    return out


body, nav = [], []
chapter = 0
started = in_toc = False
org = []  # pending org chart rows


def flush_org():
    if not org:
        return
    parts, last = [], None
    for boxes, kind in org:
        if last is not None:  # an arrow between levels, none between the two rows of teams
            parts.append('<div class="org-gap"></div>' if last == kind == "team" else '<div class="org-arrow">▼</div>')
        parts.append(f'<div class="org-row {kind}">' + "".join(f"<div>{b}</div>" for b in boxes) + "</div>")
        last = kind
    body.append('<figure class="org">' + "".join(parts) + "</figure>")
    org.clear()


for el in doc.element.body.iterchildren():
    if el.tag == qn("w:p"):
        p = Paragraph(el, doc)
        txt = p.text.strip()
        if not txt:
            continue
        if txt == "የሰነዱ መረጃ":
            started = True
        if not started or p.style.name.startswith("TOC"):
            continue
        if txt == "ማውጫ":
            in_toc = True
            continue
        if txt == "▼":
            continue
        if p.style.name == "Heading 1":
            flush_org()
            in_toc = False
            chapter += 1
            nav.append(f'<a href="#c{chapter}">{E(txt)}</a>')
            body.append(f'<h2 id="c{chapter}">{E(txt)}</h2>')
            continue
        if in_toc:
            continue
        if org and not (p.runs and all(r.italic for r in p.runs if r.text)):
            flush_org()
        runs = [r for r in p.runs if r.text]
        if p.style.name == "Heading 2":
            body.append(f"<h3>{E(txt)}</h3>")
        elif txt.startswith("■"):
            rr = runs[1:]
            lead = "".join(r.text for r in rr if r.bold).strip()
            rest = "".join(r.text for r in rr if not r.bold).strip()
            body.append(f'<p class="item">' + (f"<b>{E(lead)}</b> " if lead else "") + E(rest) + "</p>")
        elif len(runs) == 1 and runs[0].bold and color(runs[0]) == ORANGE:
            body.append(f"<h4>{E(txt)}</h4>")
        elif len(runs) == 1 and runs[0].bold:
            body.append(f'<p class="caption">{E(txt)}</p>')
        elif runs and all(r.italic for r in runs):
            if org:
                flush_org()
                body[-1] = body[-1].replace("</figure>", f"<figcaption>{E(txt)}</figcaption></figure>")
            else:
                body.append(f'<p class="note">{E(txt)}</p>')
        elif runs and runs[0].bold and len(runs) > 1:
            lead = "".join(r.text for r in runs if r.bold).strip()
            rest = "".join(r.text for r in runs if not r.bold).strip()
            body.append(f"<p><b>{E(lead)}</b> {E(rest)}</p>")
        else:
            body.append(f"<p>{E(txt)}</p>")
    elif el.tag == qn("w:tbl") and started:
        t = Table(el, doc)
        rows = t.rows
        if len(rows) == 1:  # a row of org chart boxes
            cells = [c for c in unique_cells(rows[0]) if c.text.strip()]
            f = fill(cells[0])
            kind = "top" if f == NAVY else "office" if f == ORANGE else "team"
            org.append(([cell_html(c) for c in cells], kind))
            continue
        flush_org()
        if fill(rows[0].cells[0]) != NAVY:  # label and value, no header row
            trs = "".join(f"<tr><th>{cell_html(r.cells[0])}</th><td>{cell_html(r.cells[1])}</td></tr>" for r in rows)
            body.append(f'<table class="kv">{trs}</table>')
            continue
        head = unique_cells(rows[0])
        gantt = len(head) > 8
        ths = "".join(f"<th>{cell_html(c)}</th>" for c in head)
        trs = []
        for r in rows[1:]:
            cells = unique_cells(r)
            if len(cells) == 1 and len(head) > 1:
                trs.append(f'<tr class="band"><td colspan="{len(head)}">{cell_html(cells[0])}</td></tr>')
                continue
            tds = []
            for c in cells:
                if gantt and not c.text.strip():
                    tds.append('<td class="on"></td>' if fill(c) == ORANGE else "<td></td>")
                else:
                    tds.append(f"<td>{cell_html(c)}</td>")
            trs.append("<tr>" + "".join(tds) + "</tr>")
        cls = "gantt" if gantt else "stack" if len(head) > 2 else "two"
        table = f'<table class="{cls}"><thead><tr>{ths}</tr></thead><tbody>{"".join(trs)}</tbody></table>'
        body.append(f'<div class="scroll">{table}</div>' if gantt else table)
flush_org()

page = (HERE / "web_template.html").read_text(encoding="utf-8")
page = page.replace("{{NAV}}", "\n".join(nav)).replace("{{BODY}}", "\n".join(body))
OUT.parent.mkdir(exist_ok=True)
OUT.write_text(page, encoding="utf-8")
print("saved", OUT, len(page), "chapters", chapter)
