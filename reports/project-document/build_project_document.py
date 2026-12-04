# -*- coding: utf-8 -*-
"""
Builds the Amharic project proposal for the Agelgay system.

A standalone proposal: it names no earlier draft and reports no pilot as done;
the pilot appears only as a planned phase. The body text lives in
proposal_body_a.py (summary, chapters 1-6), proposal_body_b.py (chapters 7-15,
appendices A and B) and proposal_refs.py (references and role duties).

Run:  python reports/project-document/build_project_document.py
Output: reports/project-document/Agelgay_Project_Proposal_Amharic.docx

Page design, fonts, colours and table helpers come from the pilot training
programme builder, and the closing steps from the full-rollout terms of
reference builder, so all the bureau's Agelgay documents look alike.
"""
from pathlib import Path

HERE = Path(__file__).resolve().parent
PROGRAMME = HERE.parent / "pilot-training" / "build_programme_docx.py"
ZIKRE = HERE.parent / "zikre-tegbar" / "build_zikre_tegbar.py"

_source = PROGRAMME.read_text(encoding="utf-8")
exec(compile(_source[: _source.index("# ───────────────────────── cover")], str(PROGRAMME), "exec"))

OUT = HERE / "Agelgay_Project_Proposal_Amharic.docx"


def item(text, lead=None):
    """One listed point: an orange marker, an optional bold lead, justified text."""
    par = doc.add_paragraph()
    par.alignment = WD_ALIGN_PARAGRAPH.JUSTIFY
    par.paragraph_format.left_indent = Cm(0.9)
    par.paragraph_format.first_line_indent = Cm(-0.5)
    par.paragraph_format.space_after = Pt(4)
    add_run(par, "■  ", size=8, color=ORANGE_RGB, font=HEAD_FONT)
    if lead:
        add_run(par, lead + " ", bold=True, color=NAVY_RGB)
    add_run(par, text)
    return par


def h3(text):
    par = doc.add_paragraph()
    par.paragraph_format.space_before = Pt(8)
    par.paragraph_format.space_after = Pt(3)
    par.paragraph_format.keep_with_next = True
    add_run(par, text, bold=True, size=11.5, color=ORANGE_RGB, font=HEAD_FONT)
    return par


def caption(text):
    """A small heading placed right above a table."""
    par = doc.add_paragraph()
    par.paragraph_format.space_before = Pt(6)
    par.paragraph_format.space_after = Pt(4)
    par.paragraph_format.keep_with_next = True
    add_run(par, text, bold=True, size=11, color=NAVY_RGB, font=HEAD_FONT)
    return par


def source_line(text):
    par = doc.add_paragraph()
    par.paragraph_format.space_after = Pt(8)
    add_run(par, text, size=9.5, color=GREY_RGB, italic=True)
    return par


def _widths(rows, total=CONTENT_W):
    cols = len(rows[0])
    weights = []
    for c in range(cols):
        lengths = [len(r[c]) for r in rows if c < len(r)]
        avg = sum(lengths) / max(len(lengths), 1)
        longest_word = max((len(w) for r in rows if c < len(r) for w in r[c].split()), default=3)
        weights.append(max(avg, 3, longest_word * 1.6) ** 0.75)
    scale = total / sum(weights)
    widths = [max(w * scale, 1.3) for w in weights]
    over = sum(widths) - total
    if over > 0:  # take the overflow from the widest column
        widths[widths.index(max(widths))] -= over
    return widths


def tbl(rows, widths=None, font_size=10.5):
    """First row is the header; long-text columns are justified, short ones centred."""
    head, data = rows[0], rows[1:]
    widths = widths or _widths(rows)
    justify, center = [], []
    for c in range(len(head)):
        cells = [r[c] for r in data]
        avg = sum(len(x) for x in cells) / max(len(cells), 1)
        if avg > 45:
            justify.append(c)
        elif c > 0 and max((len(x) for x in cells), default=0) <= 4:
            center.append(c)
    table = make_table(head, [tuple(r) for r in data], widths, justify_cols=tuple(justify),
                       center_cols=tuple(center), font_size=font_size)
    # Never leave the header alone at the foot of a page; keep short tables in one piece.
    kept = table.rows[:-1] if len(data) <= 3 else table.rows[:1]
    for row in kept:
        for cell in row.cells:
            for par in cell.paragraphs:
                par.paragraph_format.keep_with_next = True
    return table


def kv_table(rows, widths=(5.0, 12.0), size=10.5):
    """Two columns without a header: a shaded bold label and its value."""
    table = doc.add_table(rows=0, cols=2)
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = False
    table_borders(table)
    for label, value in rows:
        tr = table.add_row()
        no_split(tr)
        for i, text in enumerate((label, value)):
            cell = tr.cells[i]
            cell.width = Cm(widths[i])
            cell_margins(cell)
            if i == 0:
                shade(cell, BAND)
            par = cell.paragraphs[0]
            par.paragraph_format.space_after = Pt(0)
            add_run(par, text, size=size, bold=i == 0, color=NAVY_RGB if i == 0 else None,
                    font=HEAD_FONT if i == 0 else BODY_FONT)
    doc.add_paragraph().paragraph_format.space_after = Pt(2)
    return table


def gantt(rows):
    """Month plan: the activity column, then one narrow column per month; active months are shaded."""
    months = len(rows[0]) - 1
    widths = [5.0] + [(CONTENT_W - 5.0) / months] * months
    table = make_table(rows[0], [tuple(r) for r in rows[1:]], widths, center_cols=tuple(range(1, months + 1)),
                       font_size=8.5)
    for r, row in enumerate(table.rows[1:], start=1):
        for c, cell in enumerate(row.cells[1:], start=1):
            if rows[r][c] == "■":
                shade(cell, ORANGE)
                for par in cell.paragraphs:
                    for run in par.runs:
                        run.text = ""
            elif r == 1:
                shade(cell, BAND)
    return table


def page_break():
    doc.add_paragraph().add_run().add_break(WD_BREAK.PAGE)


def _box_row(labels, fill, text_rgb, width, size=10):
    """One row of boxes of equal width, centred on the page, with gaps between them."""
    gap = 0.4
    cols = len(labels) * 2 - 1
    table = doc.add_table(rows=1, cols=cols)
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    table.autofit = False
    for i in range(cols):
        cell = table.rows[0].cells[i]
        cell.width = Cm(width if i % 2 == 0 else gap)
        cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
        par = cell.paragraphs[0]
        par.paragraph_format.space_after = Pt(0)
        if i % 2 == 0:
            shade(cell, fill)
            cell_margins(cell, 90, 90, 80, 80)
            par.alignment = WD_ALIGN_PARAGRAPH.CENTER
            add_run(par, labels[i // 2], bold=True, size=size, color=text_rgb, font=HEAD_FONT)
    no_split(table.rows[0])
    for par in (c.paragraphs[0] for c in table.rows[0].cells):
        par.paragraph_format.keep_with_next = True
    return table


def _arrow():
    par = doc.add_paragraph()
    par.alignment = WD_ALIGN_PARAGRAPH.CENTER
    par.paragraph_format.space_after = Pt(0)
    par.paragraph_format.space_before = Pt(0)
    par.paragraph_format.keep_with_next = True
    add_run(par, "▼", size=11, color=ORANGE_RGB, font=HEAD_FONT)


def org_chart():
    """The Agelgay project structure drawn as rows of boxes."""
    white = RGBColor(0xFF, 0xFF, 0xFF)
    _box_row(["የበላይ አመራር ኮሚቴ\n(በከተማ አስተዳደሩ ከፍተኛ አመራር የሚመራ)"], NAVY, white, 9.0)
    _arrow()
    _box_row(["የፕሮጀክት መሪ ኮሚቴ", "የፕሮጀክቱ የበላይ ተጠሪ\n(የቢሮው ኃላፊ)", "የቴክኒክና የሙያ ኮሚቴ"], NAVY, white, 5.0)
    _arrow()
    _box_row(["የአገልጋይ ፕሮጀክት ጽሕፈት ቤት\n(የፕሮጀክት ሥራ አስኪያጅ)"], ORANGE, white, 9.0)
    _arrow()
    teams = ["1. የፕሮጀክት አስተዳደርና ዕቅድ", "2. የሥራ ሂደት ትንተናና ንድፍ", "3. የሶፍትዌር ልማት", "4. የጥራት ማረጋገጫና ፍተሻ",
             "5. የመሠረተ ልማትና የመረጃ ደኅንነት", "6. የመረጃ ትንተናና አስተውሎት", "7. የሥልጠና፣ የድጋፍና የለውጥ አስተዳደር",
             "8. የተቋማት ትግበራ አስተባባሪዎች"]
    _box_row(teams[:4], SECTION_FILL, NAVY_RGB, 3.95, size=9.5)
    doc.add_paragraph().paragraph_format.space_after = Pt(0)
    _box_row(teams[4:], SECTION_FILL, NAVY_RGB, 3.95, size=9.5)
    par = doc.add_paragraph()
    par.paragraph_format.space_before = Pt(4)
    add_run(par, "የለውጥ ቁጥጥር ቦርዱና ገለልተኛ የጥራት ማረጋገጫ ቡድኑ ከጽሕፈት ቤቱ ውጭ ሆነው ለበላይ ተጠሪው ሪፖርት ያደርጋሉ፤ "
                 "በየተቋሙ የትግበራ ኮሚቴዎችና የሥርዓቱ ተጠሪዎች ከትግበራ አስተባባሪዎች ጋር ይሠራሉ።", size=10, color=GREY_RGB, italic=True)


# ───────────────────────── cover ─────────────────────────

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(60)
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
add_run(par, "የፕሮጀክት ፕሮፖዛል", bold=True, size=30, color=NAVY_RGB, font=HEAD_FONT)

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(14)
add_run(par, "በቴክኖሎጂ የተደገፈ፣ ቀልጣፋና ተገልጋይን ማዕከል ያደረገ", bold=True, size=15, color=ORANGE_RGB, font=HEAD_FONT)
par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_run(par, "የመንግሥት አገልግሎት ለአዲስ አበባ", bold=True, size=15, color=ORANGE_RGB, font=HEAD_FONT)

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(30)
add_run(par, "ለውይይትና ለውሳኔ የቀረበ", size=13, color=GREY_RGB, font=HEAD_FONT)

par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
par.paragraph_format.space_before = Pt(130)
add_run(par, "ኅዳር 2019 ዓ.ም.", size=13, color=GREY_RGB, font=HEAD_FONT)
par = doc.add_paragraph()
par.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_run(par, "አዲስ አበባ", size=13, color=GREY_RGB, font=HEAD_FONT)
par.add_run().add_break(WD_BREAK.PAGE)

# ───────────────────────── project details, control, acronyms ─────────────────────────

caption("የሰነዱ መረጃ")
kv_table([
    ("የፕሮጀክቱ መጠሪያ", "የአዲስ አበባ የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (AA-IEMSS)"),
    ("የሥርዓቱ የአገልግሎት ስም", "«አገልጋይ»፤ በማያ ገጾች ላይ ለተጠቃሚዎች የሚታየው የሥርዓቱ መጠሪያ"),
    ("የቀረበው ባለቤት", "የአዲስ አበባ ከተማ አስተዳደር ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ፤ በውሳኔ ሰጪው አካል የሚጸድቅ"),
    ("ያዘጋጀው", "የፕሮጀክት ዝግጅት ቡድን፣ ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ"),
    ("የሚቀርብለት", "የከተማ አስተዳደሩ ካቢኔ ወይም ከንቲባው የሚሰይመው የውሳኔ አካል"),
    ("የትግበራ ቦታ", "የአዲስ አበባ ከተማ አስተዳደር ተቋማት፣ ክፍለ ከተሞችና ወረዳዎች"),
    ("የትግበራ ጊዜ", "ቢያንስ ሁለት ዓመት (24 ወራት) ከታኅሣሥ 2019 ዓ.ም. ጀምሮ፤ በመጨረሻው ሙሉ ሥራው ለቢሮው ቋሚ መዋቅር ተላልፎ ፕሮጀክቱ ይዘጋል"),
    ("የሰነዱ ሁኔታ", "ለውይይትና ለውሳኔ የቀረበ ረቂቅ"),
    ("ቀን", "ኅዳር 25 ቀን 2019 ዓ.ም."),
], size=10)

caption("የሰነድ ቁጥጥር")
make_table(["ሚና", "ስምና ኃላፊነት", "ፊርማ", "ቀን"],
           [("ያዘጋጀው", "", "", ""), ("የገመገመው", "", "", ""), ("ያጸደቀው", "", "", "")],
           [3.2, 7.4, 3.4, 3.0])

caption("ምህጻረ ቃላት")
tbl([["ምህጻረ ቃል", "ሙሉ ትርጉም"],
     ["AA-IEMSS", "የአዲስ አበባ የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት (Addis Ababa Integrated Employee Management & Service System)"],
     ["ICT / አይሲቲ", "የኢንፎርሜሽንና ኮሙኒኬሽን ቴክኖሎጂ"],
     ["ISO", "ዓለም አቀፉ የደረጃዎች ድርጅት"],
     ["NFC", "ካርዱን ወደ አንባቢው በማቅረብ ብቻ የሚነበብ መለያ"],
     ["QR", "በስልክ ካሜራ የሚነበብ ባለ ካሬ ኮድ"],
     ["እ.ኤ.አ.", "እንደ ፈረንጆች አቆጣጠር፤ ምልክት የሌላቸው ዓመታት በኢትዮጵያ ቀን አቆጣጠር ናቸው"]],
    widths=[3.4, 13.6], font_size=9.5)

# ───────────────────────── contents ─────────────────────────

par = doc.add_paragraph()
par.paragraph_format.page_break_before = True
par.paragraph_format.space_after = Pt(14)
add_run(par, "ማውጫ", bold=True, size=18, color=NAVY_RGB, font=HEAD_FONT)
bottom_rule(par, color=ORANGE, size=12)
for level, indent in ((1, 0), (2, 0.6)):
    # Word fills the contents with its built-in "toc N" styles (id TOCN), so style those.
    st = next((s for s in doc.styles if s.style_id == f"TOC{level}"), None)
    if st is None:
        st = doc.styles.add_style(f"toc {level}", 1)
        st.element.set(qn("w:styleId"), f"TOC{level}")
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
    st.paragraph_format.line_spacing = 1.0
    st.paragraph_format.space_after = Pt(2 if level == 1 else 1)
    st.paragraph_format.space_before = Pt(4 if level == 1 else 0)
toc = doc.add_paragraph()
add_field(toc, 'TOC \\o "1-2" \\h \\z \\u', size=12)
toc.add_run().add_break(WD_BREAK.PAGE)

section.different_first_page_header_footer = True
hp = section.header.paragraphs[0]
hp.alignment = WD_ALIGN_PARAGRAPH.LEFT
add_run(hp, "አገልጋይ — የፕሮጀክት ፕሮፖዛል", size=9, color=GREY_RGB, font=HEAD_FONT)
bottom_rule(hp, color=BORDER, size=6)
fp = section.footer.paragraphs[0]
fp.alignment = WD_ALIGN_PARAGRAPH.CENTER
add_run(fp, "ገጽ ", size=9, color=GREY_RGB, font=HEAD_FONT)
add_field(fp, "PAGE")

# ───────────────────────── body ─────────────────────────
_base_make_table = make_table


def make_table(*args, **kwargs):
    """Every table keeps its header row with the first data row, so a header never ends a page."""
    table = _base_make_table(*args, **kwargs)
    for cell in table.rows[0].cells:
        for par in cell.paragraphs:
            par.paragraph_format.keep_with_next = True
    return table


for _part in ("proposal_body_a.py", "proposal_body_b.py", "proposal_refs.py"):
    exec(compile((HERE / _part).read_text(encoding="utf-8"), str(HERE / _part), "exec"))

# Closing steps of the terms of reference builder: element order and zoom, then save.
_zsource = ZIKRE.read_text(encoding="utf-8")
exec(compile(_zsource[_zsource.index("# The shared helpers append"):], str(ZIKRE), "exec"))
