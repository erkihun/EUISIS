# -*- coding: utf-8 -*-
"""
Builds the A4 Word document that describes every Agelgay module: what it is,
who uses it, its main parts, how its work is carried out, the principles it
applies and the benefits it brings.

Run:  python reports/modules-explained/build_modules_doc.py
Then: powershell -File reports/modules-explained/finish_doc.ps1   (fills the contents table, exports PDF)
Output: reports/modules-explained/Agelgay_Modules_Description_Amharic.docx

Chapters 1-11 are in doc_body.py. Module text comes from intro.json and c1-c3.json (the same text as the slide
deck). Page design, fonts, colours and table helpers come from the pilot
training programme builder, and the closing steps from the full-rollout terms
of reference builder, so all the bureau's Agelgay documents look alike.
"""
import json
import re
from pathlib import Path

HERE = Path(__file__).resolve().parent
PROGRAMME = HERE.parent / "pilot-training" / "build_programme_docx.py"
ZIKRE = HERE.parent / "zikre-tegbar" / "build_zikre_tegbar.py"

_source = PROGRAMME.read_text(encoding="utf-8")
exec(compile(_source[: _source.index("# ───────────────────────── cover")], str(PROGRAMME), "exec"))

OUT = HERE / "Agelgay_Modules_Description_Amharic_Revised.docx"


def gov(t):
    """Government-office wording for two loan words; «የእኔ ዳሽቦርድ» is a menu name and stays."""
    t = t.replace("ዳሽቦርድና (በማጠቃለያ) በሕዝብ", "ዳሽቦርድና በሕዝብ")
    t = t.replace("በእኔ ዳሽቦርድ", "በ«የእኔ ዳሽቦርድ» ገጽ").replace("ከእኔ ዳሽቦርድ", "ከ«የእኔ ዳሽቦርድ» ገጽ")
    t = t.replace("በሠራተኛው ዳሽቦርድ", "በሠራተኛው «የእኔ ዳሽቦርድ» ገጽ").replace("ዳሽቦርዱ", "ማጠቃለያ ገጹ")
    return re.sub(r"(?<!የእኔ )ዳሽቦርድ(?!»)", "ማጠቃለያ ገጽ", t).replace("ፖርታል", "መግቢያ ገጽ")


INTRO = json.loads((HERE / "intro.json").read_text(encoding="utf-8"))
MODS = {}
for name in ("c1", "c2", "c3"):
    for m in json.loads((HERE / f"{name}.json").read_text(encoding="utf-8")):
        MODS[m["num"]] = m


def item(text, lead=None, indent=0.9):
    par = doc.add_paragraph()
    par.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    par.paragraph_format.left_indent = Cm(indent)
    par.paragraph_format.first_line_indent = Cm(-0.5)
    par.paragraph_format.space_after = Pt(4)
    add_run(par, "■  ", size=8, color=ORANGE_RGB, font=HEAD_FONT)
    if lead:
        add_run(par, lead + " ", bold=True, color=NAVY_RGB)
    add_run(par, text)
    return par


def step(n, text):
    par = doc.add_paragraph()
    par.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    par.paragraph_format.left_indent = Cm(0.9)
    par.paragraph_format.first_line_indent = Cm(-0.6)
    par.paragraph_format.space_after = Pt(4)
    add_run(par, f"{n}.  ", bold=True, color=NAVY_RGB, font=HEAD_FONT, size=11)
    add_run(par, text)
    return par


def subhead(text):
    par = doc.add_paragraph()
    par.paragraph_format.space_before = Pt(8)
    par.paragraph_format.space_after = Pt(4)
    par.paragraph_format.keep_with_next = True
    add_run(par, text, bold=True, size=12, color=ORANGE_RGB, font=HEAD_FONT)
    return par


# ───────────────────────── cover ─────────────────────────

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(70)
add_run(par, "የአዲስ አበባ ከተማ አስተዳደር", bold=True, size=16, color=NAVY_RGB, font=HEAD_FONT)
par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_run(par, "ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ", bold=True, size=16, color=NAVY_RGB, font=HEAD_FONT)
bottom_rule(par, color=ORANGE, size=18)

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(80)
add_run(par, "የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (አገልጋይ)", size=14, color=GREY_RGB, font=HEAD_FONT)

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(18)
add_run(par, "የሥርዓቱ ሞጁሎች ዝርዝር መግለጫ", bold=True, size=26, color=NAVY_RGB, font=HEAD_FONT)

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(14)
add_run(par, "የሞጁሎቹ ዓላማ፣ ተጠቃሚዎች፣ ዋና ዋና ተግባራት፣", bold=True, size=15, color=ORANGE_RGB, font=HEAD_FONT)
par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_run(par, "የሥራ ሂደትና የአሠራር ደንቦች", bold=True, size=15, color=ORANGE_RGB, font=HEAD_FONT)

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(150)
add_run(par, "ኅዳር 2019 ዓ.ም.", size=13, color=GREY_RGB, font=HEAD_FONT)
par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_run(par, "አዲስ አበባ", size=13, color=GREY_RGB, font=HEAD_FONT)
par.add_run().add_break(WD_BREAK.PAGE)

# ───────────────────────── contents ─────────────────────────

par = doc.add_paragraph()
par.paragraph_format.space_after = Pt(10)
add_run(par, "የሰነዱ መረጃ", bold=True, size=14, color=NAVY_RGB, font=HEAD_FONT)
make_table(["መለያ", "መረጃ"], [
    ("የሰነዱ ርዕስ", "የሥርዓቱ ሞጁሎች ዝርዝር መግለጫ"),
    ("የሥርዓቱ ስም", "የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (አገልጋይ)"),
    ("ያዘጋጀው", "የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ"),
    ("ስሪት", "1.0"),
    ("ቀን", "ኅዳር 25 ቀን 2019 ዓ.ም."),
], [4.6, 12.4])
par = doc.add_paragraph()
par.paragraph_format.space_before = Pt(18)
par.paragraph_format.space_after = Pt(14)
add_run(par, "ማውጫ", bold=True, size=18, color=NAVY_RGB, font=HEAD_FONT)
bottom_rule(par, color=ORANGE, size=12)
for level, indent in ((1, 0), (2, 0.6)):
    st = doc.styles[f"TOC {level}"] if f"TOC {level}" in [s.name for s in doc.styles] else doc.styles.add_style(f"TOC {level}", 1)
    st.font.name = BODY_FONT
    st.font.size = Pt(12 if level == 1 else 11)
    st.font.bold = level == 1
    st.font.color.rgb = NAVY_RGB if level == 1 else GREY_RGB
    rpr = st.element.get_or_add_rPr()
    fonts = rpr.find(qn("w:rFonts"))
    if fonts is None:
        fonts = OxmlElement("w:rFonts")
        rpr.append(fonts)
    for attr in ("w:ascii", "w:hAnsi", "w:cs", "w:eastAsia"):
        fonts.set(qn(attr), BODY_FONT)
    st.paragraph_format.left_indent = Cm(indent)
    st.paragraph_format.space_after = Pt(4 if level == 1 else 2)
    st.paragraph_format.space_before = Pt(6 if level == 1 else 0)
toc = doc.add_paragraph()
add_field(toc, 'TOC \\o "1-2" \\h \\z \\u', size=12)
toc.add_run().add_break(WD_BREAK.PAGE)

section.different_first_page_header_footer = True
hp = section.header.paragraphs[0]
hp.alignment = WD_ALIGN_PARAGRAPH.LEFT
add_run(hp, "አገልጋይ — የሥርዓቱ ሞጁሎች ዝርዝር መግለጫ", size=9, color=GREY_RGB, font=HEAD_FONT)
bottom_rule(hp, color=BORDER, size=6)
fp = section.footer.paragraphs[0]
fp.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_run(fp, "ገጽ ", size=9, color=GREY_RGB, font=HEAD_FONT)
add_field(fp, "PAGE")

# ───────────────────────── chapters 1 – 11 ─────────────────────────

exec(compile((HERE / "doc_body.py").read_text(encoding="utf-8"), str(HERE / "doc_body.py"), "exec"))

# ───────────────────────── closing steps (schema order, zoom, save) ─────────────────────────

_zsource = ZIKRE.read_text(encoding="utf-8")
_tail = _zsource[_zsource.index("# The shared helpers append"):]
exec(compile(_tail, str(ZIKRE), "exec"))
