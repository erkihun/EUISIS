# -*- coding: utf-8 -*-
"""Builds the sample chapter of the user manual (chapter 11, leave) as an A4 Word file.

Run from the repository root:
    python reports/user-manual/tools/build_sample_leave.py
"""
import os
import struct

from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Pt, RGBColor

HERE = os.path.dirname(os.path.abspath(__file__))
ROOT = os.path.dirname(HERE)
IMG = os.path.join(ROOT, 'img')
OUT = os.path.join(ROOT, 'አገልጋይ-የተጠቃሚ-መመሪያ-ናሙና-ምዕራፍ-11-ፈቃድ.docx')

BODY_FONT = 'Nyala'
HEAD_FONT = 'Ebrima'
BLUE = RGBColor(0x1F, 0x4E, 0x9A)
ORANGE = RGBColor(0xE8, 0x77, 0x22)
GREY = RGBColor(0x55, 0x5F, 0x6B)
CONTENT_CM = 16.5

doc = Document()


def set_fonts(run, name, size, bold=False, color=None, italic=False):
    run.font.name = name
    run.font.size = Pt(size)
    run.font.bold = bold
    run.font.italic = italic
    if color is not None:
        run.font.color.rgb = color
    rpr = run._element.get_or_add_rPr()
    fonts = rpr.find(qn('w:rFonts'))
    if fonts is None:
        fonts = OxmlElement('w:rFonts')
        rpr.append(fonts)
    for attr in ('w:ascii', 'w:hAnsi', 'w:cs', 'w:eastAsia'):
        fonts.set(qn(attr), name)


def para(text='', size=11.5, bold=False, color=None, font=BODY_FONT, align=None, before=0, after=6,
         left=0, first=0, keep=False, line=1.25):
    p = doc.add_paragraph()
    fmt = p.paragraph_format
    fmt.space_before = Pt(before)
    fmt.space_after = Pt(after)
    fmt.line_spacing = line
    fmt.left_indent = Cm(left)
    fmt.first_line_indent = Cm(first)
    fmt.keep_with_next = keep
    if align is not None:
        p.alignment = align
    if text:
        add(p, text, size, bold, color, font)
    return p


def add(p, text, size=11.5, bold=False, color=None, font=BODY_FONT, italic=False):
    """Adds text to a paragraph; parts between ** ** are set bold."""
    parts = text.split('**')
    for i, part in enumerate(parts):
        if part:
            set_fonts(p.add_run(part), font, size, bold or i % 2 == 1, color, italic)
    return p


def heading(text, level):
    p = doc.add_paragraph(style='Heading %d' % level)
    sizes = {1: 20, 2: 14.5, 3: 12.5}
    fmt = p.paragraph_format
    fmt.space_before = Pt({1: 0, 2: 16, 3: 10}[level])
    fmt.space_after = Pt({1: 10, 2: 6, 3: 4}[level])
    fmt.keep_with_next = True
    set_fonts(p.add_run(text), HEAD_FONT, sizes[level], True, BLUE if level < 3 else RGBColor(0x22, 0x2B, 0x36))
    if level == 2:
        ppr = p._p.get_or_add_pPr()
        borders = OxmlElement('w:pBdr')
        bottom = OxmlElement('w:bottom')
        for k, v in (('w:val', 'single'), ('w:sz', '6'), ('w:space', '2'), ('w:color', 'E87722')):
            bottom.set(qn(k), v)
        borders.append(bottom)
        ppr.append(borders)
    return p


def body(text, **kw):
    return para(text, align=WD_ALIGN_PARAGRAPH.JUSTIFY, **kw)


def bullet(text):
    p = para(left=0.9, first=-0.45, after=3)
    add(p, '•  ', 11.5, True, ORANGE)
    add(p, text)
    return p


def step(number, text, result=None):
    p = para(left=0.9, first=-0.9, after=3, keep=result is not None)
    add(p, '%d.' % number, 11.5, True, BLUE, HEAD_FONT)
    p.add_run('\t')
    add(p, text)
    tabs = p.paragraph_format.tab_stops
    tabs.add_tab_stop(Cm(0.9))
    if result:
        r = para(left=0.9, after=6)
        add(r, 'ውጤት፦ ', 11, True, GREY)
        add(r, result, 11, False, GREY)
    return p


def cell_shade(cell, fill):
    tcpr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement('w:shd')
    shd.set(qn('w:val'), 'clear')
    shd.set(qn('w:color'), 'auto')
    shd.set(qn('w:fill'), fill)
    tcpr.append(shd)


def cell_borders(cell, **edges):
    tcpr = cell._tc.get_or_add_tcPr()
    borders = OxmlElement('w:tcBorders')
    for edge in ('top', 'left', 'bottom', 'right'):
        spec = edges.get(edge)
        el = OxmlElement('w:' + edge)
        if spec:
            el.set(qn('w:val'), 'single')
            el.set(qn('w:sz'), str(spec[0]))
            el.set(qn('w:color'), spec[1])
        else:
            el.set(qn('w:val'), 'nil')
        borders.append(el)
    tcpr.append(borders)


def cell_margins(cell, top=80, bottom=80, left=140, right=140):
    tcpr = cell._tc.get_or_add_tcPr()
    mar = OxmlElement('w:tcMar')
    for k, v in (('top', top), ('left', left), ('bottom', bottom), ('right', right)):
        el = OxmlElement('w:' + k)
        el.set(qn('w:w'), str(v))
        el.set(qn('w:type'), 'dxa')
        mar.append(el)
    tcpr.append(mar)


def box(label, text, color_hex, fill):
    """A one-cell box with a coloured bar on the left: notes and warnings."""
    t = doc.add_table(rows=1, cols=1)
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    c = t.rows[0].cells[0]
    c.width = Cm(CONTENT_CM)
    cell_shade(c, fill)
    cell_borders(c, left=(36, color_hex))
    cell_margins(c, 100, 100, 200, 160)
    p = c.paragraphs[0]
    p.paragraph_format.space_after = Pt(0)
    p.paragraph_format.line_spacing = 1.2
    cant = OxmlElement('w:cantSplit')
    cant.set(qn('w:val'), 'true')
    t.rows[0]._tr.get_or_add_trPr().append(cant)
    add(p, label + '፦ ', 11, True, RGBColor.from_string(color_hex), HEAD_FONT)
    add(p, text, 11)
    para(after=2, size=4)


def note(text):
    box('ማስታወሻ', text, '1F4E9A', 'EAF1FB')


def warning(text):
    box('ማስጠንቀቂያ', text, 'C0392B', 'FDECEA')


def png_size(path):
    with open(path, 'rb') as f:
        head = f.read(24)
    return struct.unpack('>II', head[16:24])


FIG = [0]


def figure(name, caption, width_cm=None):
    path = os.path.join(IMG, name)
    w, h = png_size(path)
    if width_cm is None:
        width_cm = 14.2 if h > 700 else min(CONTENT_CM - 0.4, w / 1280.0 * 17.5)
    max_h = 12.5
    if h / float(w) * width_cm > max_h:
        width_cm = max_h * w / float(h)
    t = doc.add_table(rows=1, cols=1)
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    c = t.rows[0].cells[0]
    grey = (4, 'B8C2CC')
    cell_borders(c, top=grey, left=grey, bottom=grey, right=grey)
    cell_margins(c, 40, 40, 40, 40)
    p = c.paragraphs[0]
    p.alignment = WD_ALIGN_PARAGRAPH.CENTER
    p.paragraph_format.space_after = Pt(0)
    p.paragraph_format.keep_with_next = True
    p.add_run().add_picture(path, width=Cm(width_cm))
    FIG[0] += 1
    cp = para(align=WD_ALIGN_PARAGRAPH.CENTER, before=4, after=10)
    add(cp, 'ምስል 11.%d፦ ' % FIG[0], 10, True, BLUE, HEAD_FONT)
    add(cp, caption, 10, False, GREY)
    return FIG[0]


def table(headers, rows, widths):
    t = doc.add_table(rows=1, cols=len(headers))
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    line = (4, 'B8C2CC')
    for i, h in enumerate(headers):
        c = t.rows[0].cells[i]
        c.width = Cm(widths[i])
        cell_shade(c, '1F4E9A')
        cell_borders(c, top=line, left=line, bottom=line, right=line)
        cell_margins(c)
        p = c.paragraphs[0]
        p.paragraph_format.space_after = Pt(0)
        add(p, h, 10.5, True, RGBColor(0xFF, 0xFF, 0xFF), HEAD_FONT)
    tr_pr = t.rows[0]._tr.get_or_add_trPr()
    rep = OxmlElement('w:tblHeader')
    rep.set(qn('w:val'), 'true')
    tr_pr.append(rep)
    for n, row in enumerate(rows):
        cells = t.add_row().cells
        for i, value in enumerate(row):
            c = cells[i]
            c.width = Cm(widths[i])
            if n % 2 == 1:
                cell_shade(c, 'F3F6FA')
            cell_borders(c, top=line, left=line, bottom=line, right=line)
            cell_margins(c)
            p = c.paragraphs[0]
            p.paragraph_format.space_after = Pt(0)
            p.paragraph_format.line_spacing = 1.15
            add(p, value, 10.5, i == 0)
        cant = OxmlElement('w:cantSplit')
        cant.set(qn('w:val'), 'true')
        t.rows[-1]._tr.get_or_add_trPr().append(cant)
    para(after=4, size=4)


def page_break():
    doc.add_paragraph().add_run().add_break(WD_BREAK.PAGE)


def field(paragraph, code):
    run = paragraph.add_run()
    for kind, text in (('begin', None), (None, code), ('end', None)):
        if kind:
            el = OxmlElement('w:fldChar')
            el.set(qn('w:fldCharType'), kind)
        else:
            el = OxmlElement('w:instrText')
            el.set(qn('xml:space'), 'preserve')
            el.text = text
        run._r.append(el)
    return run


# ---------------------------------------------------------------- page set-up
section = doc.sections[0]
section.page_width, section.page_height = Cm(21), Cm(29.7)
section.top_margin = section.bottom_margin = Cm(2)
section.left_margin = section.right_margin = Cm(2)
section.gutter = Cm(0.5)
section.header_distance = section.footer_distance = Cm(1)
section.different_first_page_header_footer = True

normal = doc.styles['Normal']
normal.font.name = BODY_FONT
normal.font.size = Pt(11.5)
normal.element.rPr.rFonts.set(qn('w:cs'), BODY_FONT)
normal.element.rPr.rFonts.set(qn('w:eastAsia'), BODY_FONT)

hp = section.header.paragraphs[0]
add(hp, 'አገልጋይ — የተጠቃሚ መመሪያ', 9, False, GREY, HEAD_FONT)
hp.add_run('\t\t')
add(hp, 'ምዕራፍ 11፦ ፈቃድ', 9, True, BLUE, HEAD_FONT)
fp = section.footer.paragraphs[0]
fp.alignment = WD_ALIGN_PARAGRAPH.CENTER
add(fp, 'ገጽ ', 9, False, GREY, HEAD_FONT)
set_fonts(field(fp, 'PAGE'), HEAD_FONT, 9, False, GREY)

# ---------------------------------------------------------------------- cover
para(after=70)
para('አገልጋይ', 44, True, BLUE, HEAD_FONT, WD_ALIGN_PARAGRAPH.CENTER, after=4)
para('የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት', 16, True, RGBColor(0x22, 0x2B, 0x36), HEAD_FONT,
     WD_ALIGN_PARAGRAPH.CENTER, after=40)
para('የተጠቃሚ መመሪያ', 30, True, ORANGE, HEAD_FONT, WD_ALIGN_PARAGRAPH.CENTER, after=10)
para('ክፍል ለ፦ ለሠራተኛ', 15, False, GREY, HEAD_FONT, WD_ALIGN_PARAGRAPH.CENTER, after=6)
para('ናሙና ምዕራፍ 11፦ ፈቃድ', 20, True, BLUE, HEAD_FONT, WD_ALIGN_PARAGRAPH.CENTER, after=150)
para('የአዲስ አበባ ከተማ አስተዳደር', 14, True, RGBColor(0x22, 0x2B, 0x36), HEAD_FONT, WD_ALIGN_PARAGRAPH.CENTER,
     after=2)
para('ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ', 14, True, RGBColor(0x22, 0x2B, 0x36), HEAD_FONT,
     WD_ALIGN_PARAGRAPH.CENTER, after=14)
para('ረቂቅ እትም 0.1 · ኅዳር 2019 ዓ.ም', 11, False, GREY, HEAD_FONT, WD_ALIGN_PARAGRAPH.CENTER)
page_break()

# ----------------------------------------------------------------- conventions
heading('በዚህ መመሪያ ውስጥ የተጠቀምንባቸው ምልክቶች', 2)
body('እያንዳንዱ ሥራ በደረጃ ተከፋፍሎ ቀርቧል። አንድ ደረጃ አንድ ድርጊት ብቻ ይይዛል፤ ከድርጊቱ በኋላ በገጹ ላይ የሚታየው ለውጥ «ውጤት» '
     'በሚል ቃል ተገልጿል። ደረጃዎቹን በተጻፉበት ቅደም ተከተል ይከተሉ።')
table(['ምልክት', 'ትርጉሙ'], [
    ['«ፈቃድ ይጠይቁ»', 'በድርብ ትእምርተ ጥቅስ ውስጥ የተጻፈ ቃል በገጹ ላይ ልክ እንደተጻፈው የሚያገኙት የአዝራር፣ የዝርዝር ወይም የመሙያ ቦታ ስም ነው።'],
    ['በብርቱካናማ ክብ ውስጥ ያለ ቁጥር', 'በገጽ ምስሎች ላይ የተቀመጠ መለያ ቁጥር ነው። ጽሑፉ «በቁጥር 3 የተመለከተው» ሲል በምስሉ ላይ ቁጥር 3 ያለበትን ቦታ ይመልከቱ።'],
    ['ማስታወሻ', 'ሥራውን የሚያቀልልዎ ወይም ሊያውቁት የሚገባ ተጨማሪ መረጃ ነው።'],
    ['ማስጠንቀቂያ', 'ካልተጠነቀቁ ሥራዎን ሊያበላሽ ወይም ሊመለስ የማይችል ውጤት ሊያስከትል የሚችል ነገር ነው። ማስጠንቀቂያ ሁልጊዜ ከሚመለከተው ደረጃ በፊት ይቀመጣል።'],
], [5, 11.5])
body('በምስሎቹ ላይ የሚታዩት የሠራተኞች ስሞች፣ መለያ ቁጥሮችና ቀኖች ለማሳያ የተፈጠሩ ናቸው፤ የማንንም እውነተኛ ሠራተኛ መረጃ አይወክሉም።')
page_break()

# -------------------------------------------------------------------- chapter
p = para(after=0)
add(p, 'ምዕራፍ 11', 13, True, ORANGE, HEAD_FONT)
heading('ፈቃድ', 1)

heading('11.1 ስለዚህ ሥራ', 2)
body('በአገልጋይ ሥርዓት ፈቃድ የሚጠየቀው፣ የሚወሰነውና የሚመዘገበው በወረቀት ሳይሆን በሥርዓቱ ላይ ነው። ፈቃድ የሚጠይቀው ሠራተኛው ራሱ '
     'በራሱ መለያ ገብቶ ነው፤ ማንም ሰው በእርስዎ ስም ሊጠይቅልዎ አይችልም። ጥያቄዎ በመጀመሪያ ወደ ቅርብ ኃላፊዎ ይሄዳል፤ ኃላፊዎ ካጸደቀው '
     'በኋላ የተቋምዎ የሰው ሀብት ክፍል ያረጋግጠዋል። በእያንዳንዱ ደረጃ የተደረሰበትን ውሳኔ ሥርዓቱ በማሳወቂያ ያሳውቅዎታል።')
body('በዚህ ምዕራፍ የሚከተሉትን ሥራዎች ያገኛሉ።')
for line in [
    'የቀረዎትን የፈቃድ ቀን ማየት፤',
    'ፈቃድ መጠየቅ፤',
    'በግማሽ ቀን ፈቃድ መጠየቅ፤',
    'የጥያቄዎን ሁኔታ መከታተል፤',
    'ያቀረቡትን ጥያቄ መሰረዝ፤',
    'የዓመት ዕረፍትዎን አስቀድመው በዕረፍት መርሐ ግብር ላይ ማቀድ።',
]:
    bullet(line)

heading('11.2 ይህን ሥራ ማን ይሠራዋል', 2)
body('እነዚህን ሥራዎች ለመሥራት **«ሠራተኛ»** የሚባለው ሚና ሊኖርዎት ይገባል። ይህ ሚና መለያ ለተከፈተለት እያንዳንዱ ሠራተኛ ይሰጣል፤ '
     'ስለዚህ የክፍል ኃላፊም ሆኑ የሰው ሀብት ባለሙያ የራስዎን ፈቃድ የሚጠይቁት በዚሁ መንገድ ነው። የሌሎችን ጥያቄ ማጽደቅ በክፍል ሐ፣ '
     'ፈቃድን ማረጋገጥና ማስተዳደር ደግሞ በክፍል ሠ ተገልጿል።')

heading('11.3 ከመጀመርዎ በፊት', 2)
for line in [
    'ወደ ሥርዓቱ በራስዎ መለያ ይግቡ። አገባቡ በምዕራፍ 2 ተገልጿል።',
    'መለያዎ ከሠራተኛ መዝገብዎ ጋር የተያያዘ መሆን አለበት። ካልተያያዘ ፈቃድ መጠየቅ አይችሉም፤ በዚህ ጊዜ የተቋምዎን የሰው ሀብት ክፍል ያነጋግሩ።',
    'የዓመት ዕረፍት ቀንዎ የሚሰላው ከቅጥር ቀንዎ ነው። የቅጥር ቀንዎ በመዝገብዎ ላይ ካልተሞላ የዓመት ዕረፍት ቀንዎ ዜሮ ሆኖ ይታያል።',
    'ለአንዳንድ የፈቃድ ዓይነቶች ማስረጃ ያስፈልጋል። የሐኪም ማስረጃውን ወይም ደብዳቤውን አስቀድመው በPDF ወይም በምስል መልክ ያዘጋጁ። በአንድ ጥያቄ ላይ እስከ አምስት ፋይል ማያያዝ ይችላሉ፤ የእያንዳንዱ ፋይል መጠን ከ5 ሜጋባይት መብለጥ የለበትም።',
]:
    bullet(line)

heading('11.4 የቀረዎትን የፈቃድ ቀን ማየት', 2)
step(1, 'በግራ በኩል ካለው ዝርዝር **«የእኔ ዳሽቦርድ»** የሚለውን ይጫኑ።',
     'የራስዎ የመነሻ ገጽ ይከፈታል። በላይኛው ቀኝ ጥግ ስምዎና ሚናዎ መታየቱን ያረጋግጡ፤ ይህ በምስል 11.1 ላይ በቁጥር 2 ተመልክቷል።')
step(2, 'በምስል 11.1 ላይ በቁጥር 1 የተመለከተውን **«የቀረዎት ፈቃድ»** የሚለውን ካርድ ይጫኑ። ካርዱ ራሱ የቀረዎትን የዓመት ዕረፍት ቀን ያሳያል።',
     '**«የእኔ ፈቃድ»** የሚለው ገጽ ይከፈታል።')
figure('leave-01-dashboard.png', '«የእኔ ዳሽቦርድ» ገጽ። ቁጥር 1 የቀረዎትን ፈቃድ የሚያሳየው ካርድ፣ ቁጥር 2 የገቡበት መለያ ነው።')
step(3, 'በ«የእኔ ፈቃድ» ገጽ ላይ የእያንዳንዱን የፈቃድ ዓይነት ካርድ ያንብቡ።')
body('ገጹ በምስል 11.2 እንደሚታየው የተደራጀ ነው። በቁጥር 1 የተመለከተው **«የእኔ ፈቃድ»** የሚለው ትር የተመረጠ መሆኑን ያሳያል። '
     'በቁጥር 2 የተመለከተው ትልቁ ቁጥር አሁን ለመጠየቅ ነፃ የሆኑ ቀናትዎ ናቸው። ከሥሩ በበጀት ዓመቱ የተሰጡዎት፣ እስካሁን የወሰዷቸው፣ '
     'እንዲሁም በቁጥር 3 እንደተመለከተው ጠይቀው ገና ውሳኔ ያላገኙ ቀናት ተዘርዝረዋል። በቁጥር 4 የተመለከተው **«ፈቃድ ይጠይቁ»** የሚለው '
     'አዝራር አዲስ ጥያቄ የሚጀምሩበት ነው።', left=0.9)
figure('leave-02-my-leave.png', '«የእኔ ፈቃድ» ገጽ። የዓመት ዕረፍትና የልዩ ልዩ ፈቃድ ቀሪ ቀናት በላይ፣ በቀን የማይቆጠሩት የፈቃድ ዓይነቶች ከሥር ይታያሉ።')
note('ነፃ ቀን የሚባለው ከተሰጡዎት ቀናት ላይ የወሰዷቸውና ጠይቀው ውሳኔ የሚጠብቁት ቀናት ተቀንሰው የሚቀረው ነው። ስለዚህ ጥያቄ እንዳቀረቡ ወዲያውኑ ነፃ ቀንዎ ይቀንሳል፤ ጥያቄው ውድቅ ከተደረገ ወይም ከሰረዙት ቀናቱ ይመለሳሉ።')

heading('11.5 ፈቃድ መጠየቅ', 2)
warning('ፈቃድ የሚጀምረው ጥያቄው ከቀረበበት ቀን ወይም ከዚያ በኋላ ባለ ቀን ብቻ ነው። ያለፈ ቀን መምረጥ የሚቻለው ለሕመም፣ ለወሊድና ለአባትነት ፈቃድ ብቻ ነው። ስለዚህ የዓመት ዕረፍት ለመውሰድ ሲያስቡ ጥያቄዎን ከመሄድዎ በፊት ያቅርቡ።')
step(1, 'በ«የእኔ ፈቃድ» ገጽ ላይ **«ፈቃድ ይጠይቁ»** የሚለውን አዝራር ይጫኑ።',
     '**«ፈቃድ መጠየቂያ»** የሚል ቅጽ በገጹ ላይ ይከፈታል። በቅጹ ራስጌ ስምዎና የሠራተኛ መለያ ቁጥርዎ ይታያል።')
step(2, 'በ**«የፈቃድ ዓይነት»** ዝርዝር ውስጥ የሚፈልጉትን የፈቃድ ዓይነት ይምረጡ። ይህ በምስል 11.3 ላይ በቁጥር 1 ተመልክቷል።',
     'ከዝርዝሩ ሥር ለዚያ የፈቃድ ዓይነት ነፃ የሆኑ ቀናትዎ፣ ቀናቱ የሚቆጠሩበት መንገድና ደመወዝ የሚከፈልበት መሆን አለመሆኑ ይታያል።')
step(3, '**«የፈቃዱ የመጀመሪያ ቀን»** የሚለውን ቦታ ይጫኑ፤ ከዚያ በሚከፈተው የቀን መቁጠሪያ ላይ ፈቃድዎ የሚጀምርበትን ቀን ይጫኑ።')
body('የቀን መቁጠሪያው በኢትዮጵያ አቆጣጠር ነው፤ ሲከፈት የያዝነውን ወር ያሳያል። በምስል 11.3 ላይ በቁጥር 3 እንደተመለከተው ከወሩ ስም '
     'ግራና ቀኝ ያሉትን ቀስቶች በመጫን ወደ ቀደመው ወይም ወደሚቀጥለው ወር ይሂዱ። ደብዝዘው የሚታዩ ቀናት ሊመረጡ የማይችሉ ናቸው።', left=0.9)
figure('leave-04-calendar.png', 'የፈቃድ መጠየቂያ ቅጽ የቀን መቁጠሪያው ተከፍቶ። ቁጥር 1 የፈቃድ ዓይነት፣ ቁጥር 2 የግማሽ ቀን ምርጫ፣ ቁጥር 3 የቀን መቁጠሪያው ወር ነው።')
step(4, '**«የፈቃዱ የመጨረሻ ቀን»** የሚለውን ቦታ ይጫኑ፤ ከዚያ ፈቃድዎ የሚያበቃበትን የመጨረሻ ቀን ይጫኑ።',
     'ከቀኖቹ ሥር ጥያቄው የሚወስደው የሥራ ቀን ብዛትና ከዚያ በኋላ ነፃ ሆኖ የሚቀርዎት ቀን ይታያል። በመካከሉ ያሉ የዕረፍት ቀናትና የሕዝብ በዓላት አይቆጠሩም።')
step(5, 'በ**«ምክንያት»** ቦታ ፈቃዱን የጠየቁበትን ምክንያት በአጭሩ ይጻፉ።')
step(6, 'በ**«በፈቃድ ጊዜ የሚገኙበት አድራሻ»** ቦታ በፈቃድ ላይ ሳሉ የሚገኙበትን ቦታ ይጻፉ።')
step(7, 'ማስረጃ የሚያስፈልግ ከሆነ በ**«ማስረጃ»** ሥር ያለውን የፋይል መምረጫ ይጫኑ፤ ከዚያ ያዘጋጁትን ፋይል ይምረጡ።')
step(8, 'የሞሉትን ሁሉ አንድ ጊዜ መልሰው ያንብቡ፤ ከዚያ **«ጥያቄውን ያቅርቡ»** የሚለውን አዝራር ይጫኑ። አዝራሩ በምስል 11.4 ላይ በቁጥር 7 ተመልክቷል።',
     'ቅጹ ይዘጋል፤ ጥያቄዎ **«የእኔ ጥያቄዎች»** በሚለው ሰንጠረዥ ውስጥ በአዲስ መለያ ቁጥር ይታያል።')
figure('leave-05-form-filled.png', 'የተሞላ የፈቃድ መጠየቂያ ቅጽ። ቁጥር 1 የፈቃድ ዓይነት፣ ቁጥር 2 የመጀመሪያ ቀን፣ ቁጥር 3 የመጨረሻ ቀን፣ ቁጥር 4 ምክንያት፣ ቁጥር 5 አድራሻ፣ ቁጥር 6 ማስረጃ፣ ቁጥር 7 የማቅረቢያ አዝራር ነው።')

heading('መጠናቀቁን ማረጋገጥ', 3)
body('ጥያቄዎ በትክክል መቅረቡን ለማረጋገጥ በ«የእኔ ፈቃድ» ገጽ ታችኛው ክፍል ያለውን **«የእኔ ጥያቄዎች»** ሰንጠረዥ ይመልከቱ። በምስል 11.5 '
     'እንደሚታየው በቁጥር 1 የተመለከተው የጥያቄዎ መለያ ቁጥር ነው፤ ስለ ጥያቄዎ ማንንም ሲያነጋግሩ ይህን ቁጥር ይጥቀሱ። በቁጥር 2 '
     'የተመለከተው ሁኔታ **«የቅርብ ኃላፊን ውሳኔ እየጠበቀ ነው»** የሚል መሆን አለበት። በቁጥር 3 የተመለከቱት ሦስት ነጥቦች በጥያቄው ላይ '
     'ሊወስዷቸው የሚችሏቸውን ድርጊቶች ይከፍታሉ።')
figure('leave-06-my-requests.png', 'አዲስ የቀረበ ጥያቄ በ«የእኔ ጥያቄዎች» ሰንጠረዥ ውስጥ።')

heading('11.6 በግማሽ ቀን ፈቃድ መጠየቅ', 2)
body('የዓመት ዕረፍትንና ልዩ ልዩ ፈቃድን በግማሽ ቀን መውሰድ ይቻላል። የግማሽ ቀን ፈቃድ ለአንድ ቀን ብቻ ሳይሆን ለተከታታይ ቀናትም ሊጠየቅ ይችላል፤ '
     'በዚህ ጊዜ በጊዜው ውስጥ ካለ እያንዳንዱ የሥራ ቀን ላይ ግማሽ ቀን ይቆጠራል።')
step(1, 'በክፍል 11.5 በደረጃ 1 እና 2 እንደተገለጸው ቅጹን ይክፈቱ፤ የፈቃድ ዓይነቱንም ይምረጡ።')
step(2, '**«በግማሽ ቀን»** የሚለውን ምልክት ማድረጊያ ሳጥን ይጫኑ። ይህ በምስል 11.6 ላይ በቁጥር 1 ተመልክቷል።',
     'ከሳጥኑ ጎን የቀኑን ክፍል የሚመርጡበት ዝርዝር ይታያል።')
step(3, 'በቁጥር 2 በተመለከተው ዝርዝር ውስጥ **«የጠዋት ግማሽ ቀን»** ወይም **«የከሰዓት ግማሽ ቀን»** የሚለውን ይምረጡ።')
step(4, 'የመጀመሪያውን ቀን ይምረጡ። ፈቃዱ ለአንድ ቀን ብቻ ከሆነ የመጨረሻ ቀን መምረጥ አያስፈልግዎትም።',
     'ከቀኑ ሥር ጥያቄው 0.5 የሥራ ቀን እንደሚወስድ ይታያል።')
step(5, 'ምክንያቱን ይጻፉ፤ ከዚያ **«ጥያቄውን ያቅርቡ»** የሚለውን ይጫኑ።')
figure('leave-10-half-day.png', 'የግማሽ ቀን ፈቃድ ጥያቄ። ቁጥር 1 የግማሽ ቀን ምርጫ፣ ቁጥር 2 የቀኑ ክፍል፣ ቁጥር 3 የፈቃዱ ቀን ነው።')
note('ፈቃድን በሰዓት መጠየቅ በዚህ እትም በመጠየቂያ ቅጹ ላይ አይገኝም። ለጥቂት ሰዓታት መቅረት ሲያስፈልግዎ የግማሽ ቀን ፈቃድ ይጠይቁ።')

heading('11.7 የጥያቄዎን ሁኔታ መከታተል', 2)
step(1, 'በ«የእኔ ጥያቄዎች» ሰንጠረዥ ውስጥ የጥያቄዎን መለያ ቁጥር ይጫኑ።',
     'የጥያቄው ዝርዝር በምስል 11.7 እንደሚታየው ይከፈታል።')
body('በቁጥር 1 የተመለከተው የጥያቄው የአሁን ሁኔታና ቀጥሎ ውሳኔ የሚሰጠው አካል ነው። በቁጥር 2 የተመለከተው ጥያቄዎ የሄደለት የቅርብ ኃላፊዎ ስም ነው። '
     'በቁጥር 4 በተመለከተው ቦታ ጥያቄውን ካቀረቡ በኋላም ተጨማሪ ማስረጃ ማያያዝ ይችላሉ። በቁጥር 5 የተመለከተው **«ታሪክ»** በጥያቄው ላይ የተወሰደውን '
     'እያንዳንዱን እርምጃ፣ የወሰደውን ሰውና ቀኑን በቅደም ተከተል ያሳያል።', left=0.9)
figure('leave-07-request-detail.png', 'የፈቃድ ጥያቄ ዝርዝር። ቁጥር 1 ሁኔታ፣ ቁጥር 2 ቅርብ ኃላፊ፣ ቁጥር 3 የመሰረዣ አዝራር፣ ቁጥር 4 ማስረጃ ማያያዣ፣ ቁጥር 5 ታሪክ ነው።')
step(2, 'ውሳኔ ሲሰጥ ሥርዓቱ ማሳወቂያ ይልክልዎታል። በገጹ ራስጌ ላይ ያለውን የደወል ምልክት ይጫኑ፤ ይህ በምስል 11.8 ላይ በቁጥር 1 ተመልክቷል።',
     'የደረሱዎት ማሳወቂያዎች ይዘረዘራሉ። በደወሉ ላይ ያለው ቀይ ቁጥር ያላነበቧቸውን ማሳወቂያዎች ብዛት ያሳያል።')
step(3, 'በቁጥር 2 የተመለከተውን ማሳወቂያ ያንብቡ፤ ጥያቄውን ለመክፈት በቁጥር 3 የተመለከተውን **«ይክፈቱ»** የሚለውን ይጫኑ።')
figure('leave-09-notification.png', 'ፈቃዱ መረጋገጡን የሚገልጽ ማሳወቂያ።')
body('ፈቃድዎ ሙሉ በሙሉ ሲጸድቅ በ«የእኔ ጥያቄዎች» ሰንጠረዥ ውስጥ ሁኔታው በምስል 11.9 እንደሚታየው **«ጸድቋል»** ወደሚል ይቀየራል። '
     'ከዚህ በኋላ ብቻ ነው ፈቃድዎ የተፈቀደ የሚባለው።')
figure('leave-08-approved.png', 'የጸደቀ የፈቃድ ጥያቄ።')
warning('ሁኔታው «ጸድቋል» እስኪል ድረስ ከሥራ አይቅሩ። «የቅርብ ኃላፊን ውሳኔ እየጠበቀ ነው» ወይም «የሰው ሀብት ክፍልን እየጠበቀ ነው» የሚል ሁኔታ ፈቃድ መሰጠቱን አያመለክትም።')

heading('11.8 ያቀረቡትን ጥያቄ መሰረዝ', 2)
body('ገና ውሳኔ ያላገኘ ጥያቄን እርስዎ ራስዎ መሰረዝ ይችላሉ። ፈቃዱ ከጸደቀ በኋላ መሰረዝ ወይም ማቋረጥ ካስፈለገዎ የተቋምዎን የሰው ሀብት ክፍል ያነጋግሩ።')
warning('የተሰረዘ ጥያቄ አይመለስም። ሐሳብዎን ከቀየሩ አዲስ ጥያቄ ማቅረብ ይኖርብዎታል፤ አዲሱ ጥያቄም የማጽደቁን ሂደት ከመጀመሪያ ይጀምራል።')
step(1, 'በ«የእኔ ጥያቄዎች» ሰንጠረዥ ውስጥ የጥያቄውን መለያ ቁጥር በመጫን ዝርዝሩን ይክፈቱ።')
step(2, '**«ጥያቄውን ይሰርዙ»** የሚለውን አዝራር ይጫኑ። አዝራሩ በምስል 11.7 ላይ በቁጥር 3 ተመልክቷል።',
     '**«ይህ የፈቃድ ጥያቄ ይሰረዝ?»** የሚል የማረጋገጫ ጥያቄ ይታያል።')
step(3, 'ለመሰረዝ እርግጠኛ ከሆኑ በምስል 11.10 ላይ በቁጥር 1 የተመለከተውን **«ጥያቄውን ይሰርዙ»** የሚለውን ይጫኑ። ካልሆኑ **«አይሰረዝ»** የሚለውን ይጫኑ።',
     'የጥያቄው ሁኔታ **«ተሰርዟል»** ወደሚል ይቀየራል፤ ጠይቀዋቸው የነበሩት ቀናትም ወደ ነፃ ቀናትዎ ይመለሳሉ።')
figure('leave-11-cancel-confirm.png', 'የመሰረዣ ማረጋገጫ።', 8.5)
figure('leave-12-cancelled.png', 'የተሰረዘ ጥያቄ ከጸደቀው ጥያቄ በላይ።')

heading('11.9 የዓመት ዕረፍትዎን አስቀድመው ማቀድ', 2)
body('የሥራ ክፍልዎ ሥራውን አስቀድሞ ማቀድ እንዲችል፣ በበጀት ዓመቱ መጀመሪያ ላይ የዓመት ዕረፍትዎን ለመውሰድ ያሰቡባቸውን ጊዜያት በዕረፍት መርሐ ግብርዎ ላይ ያስቀምጣሉ። '
     'የታቀደ ጊዜ ከቀሪ ቀንዎ ላይ ምንም አይቀንስም፤ ዕቅዱን የቅርብ ኃላፊዎ ያጸድቃል።')
warning('የጸደቀ የታቀደ ጊዜ የመጀመሪያው ቀን ሲደርስ ሥርዓቱ በራሱ እንደ ፈቃድ ይቆጥረዋል። ዕቅድዎን መቀየር ከፈለጉ ከዚያ ቀን በፊት ከመርሐ ግብሩ ላይ ያንሱት።')
step(1, 'በ«የእኔ ፈቃድ» ገጽ ላይ ወደ **«የዕረፍት መርሐ ግብሬ»** ክፍል ይውረዱ፤ ከዚያ በምስል 11.12 ላይ በቁጥር 1 የተመለከተውን **«ጊዜ ይጨምሩ»** የሚለውን አዝራር ይጫኑ።',
     '**«በዕረፍት መርሐ ግብሬ ላይ ጊዜ መጨመሪያ»** የሚል ቅጽ ይከፈታል።')
figure('leave-13-plan-card.png', 'የዕረፍት መርሐ ግብር ክፍል።')
step(2, 'በምስል 11.13 ላይ በቁጥር 1 በተመለከተው ቦታ ዕረፍቱ የሚጀምርበትን ቀን፣ በቁጥር 2 በተመለከተው ቦታ ደግሞ የሚያበቃበትን ቀን ይምረጡ።')
step(3, 'ለኃላፊዎ ሊገልጹት የሚፈልጉት ነገር ካለ በ**«ማስታወሻ»** ቦታ ይጻፉ።')
step(4, 'በቁጥር 3 የተመለከተውን **«በመርሐ ግብሬ ላይ ይጨምሩ»** የሚለውን አዝራር ይጫኑ።',
     'የታቀደው ጊዜ በመርሐ ግብሩ ክፍል ውስጥ ይታያል፤ የቅርብ ኃላፊዎ እስኪያጸድቀው ድረስ ማጽደቅ እየጠበቀ መሆኑ ይገለጻል።')
figure('leave-14-plan-form.png', 'በዕረፍት መርሐ ግብር ላይ ጊዜ መጨመሪያ ቅጽ።')

heading('11.10 ቀጥሎ የሚሆነው', 2)
body('ጥያቄዎን ካቀረቡ በኋላ የሚከተለው ሂደት ይከናወናል።')
step(1, 'ሥርዓቱ ጥያቄዎን ለቅርብ ኃላፊዎ ያሳውቃል። ቅርብ ኃላፊዎ የሚባለው የሥራ ክፍልዎ ኃላፊ ሆኖ በሥርዓቱ የተመዘገበው ሰው ነው።')
step(2, 'ቅርብ ኃላፊዎ ጥያቄውን ያጸድቃል ወይም ምክንያቱን ጽፎ ውድቅ ያደርጋል። ካጸደቀው ሁኔታው **«የሰው ሀብት ክፍልን እየጠበቀ ነው»** ወደሚል ይቀየራል።')
step(3, 'የተቋምዎ የሰው ሀብት ክፍል ፈቃዱን ያረጋግጣል። ሁኔታው **«ጸድቋል»** ወደሚል ይቀየራል፤ ማሳወቂያም ይደርስዎታል።')
step(4, 'የወሰዷቸው ቀናት በ«የእኔ ፈቃድ» ገጽ ላይ «የተወሰደ» በሚለው መስመር ይመዘገባሉ።')
note('የሕመም፣ የወሊድ፣ የአባትነትና ደመወዝ የሚከፈልበት ልዩ ፈቃድ ጥያቄዎች በቅርብ ኃላፊ በኩል አያልፉም፤ በቀጥታ ወደ ሰው ሀብት ክፍል ይሄዳሉ። በሥርዓቱ ላይ ቅርብ ኃላፊ ያልተመዘገበለት ሠራተኛ ጥያቄም እንዲሁ በቀጥታ ወደ ሰው ሀብት ክፍል ይሄዳል።')

heading('11.11 የተለመዱ ችግሮችና መፍትሔዎቻቸው', 2)
table(['የሚታየው ችግር', 'ምክንያቱ', 'መፍትሔው'], [
    ['የዓመት ዕረፍት ቀኔ ዜሮ ሆኖ ይታያል።', 'የቅጥር ቀንዎ በሠራተኛ መዝገብዎ ላይ አልተሞላም።', 'የተቋምዎ የሰው ሀብት ክፍል የቅጥር ቀንዎን እንዲሞላ ይጠይቁ።'],
    ['በቀን መቁጠሪያው ላይ የምፈልገው ቀን ደብዝዟል፤ አይመረጥም።', 'ቀኑ ያለፈ ቀን ነው፤ ወይም የቀን መቁጠሪያው ሌላ ወር እያሳየ ነው።', 'ከወሩ ስም ጎን ያለውን ቀስት በመጫን ወደ ትክክለኛው ወር ይሂዱ። ያለፈ ቀን የሚፈቀደው ለሕመም፣ ለወሊድና ለአባትነት ፈቃድ ብቻ ነው።'],
    ['በፈቃድ ዓይነት ዝርዝር ውስጥ የወሊድ ወይም የአባትነት ፈቃድ አይታይም።', 'የወሊድ ፈቃድ ለሴት፣ የአባትነት ፈቃድ ለወንድ ሠራተኞች ብቻ ይታያል።', 'በመዝገብዎ ላይ ያለው ጾታ ስህተት ከሆነ የሰው ሀብት ክፍል እንዲያስተካክለው ይጠይቁ።'],
    ['የግማሽ ቀን ምርጫው አይታይም።', 'የመረጡት የፈቃድ ዓይነት በግማሽ ቀን አይወሰድም።', 'የግማሽ ቀን ፈቃድ የሚቻለው ለዓመት ዕረፍትና ለልዩ ልዩ ፈቃድ ነው።'],
    ['ጥያቄዬ ለረጅም ጊዜ «የቅርብ ኃላፊን ውሳኔ እየጠበቀ ነው» እንዳለ ቀርቷል።', 'ቅርብ ኃላፊዎ ገና ውሳኔ አልሰጠም።', 'የጥያቄውን መለያ ቁጥር ጠቅሰው ቅርብ ኃላፊዎን ያስታውሱ። ኃላፊዎ ለረጅም ጊዜ የማይገኝ ከሆነ የሰው ሀብት ክፍልን ያነጋግሩ።'],
    ['«ጥያቄውን ይሰርዙ» የሚለው አዝራር አይታይም።', 'ጥያቄው ውሳኔ አግኝቷል።', 'የጸደቀን ፈቃድ ለመሰረዝ ወይም ለማቋረጥ የሰው ሀብት ክፍልን ያነጋግሩ።'],
    ['ፋይል ማያያዝ አልቻልኩም።', 'ፋይሉ PDF ወይም ምስል አይደለም፤ ወይም መጠኑ ከ5 ሜጋባይት ይበልጣል።', 'ፋይሉን ወደ PDF ይቀይሩ ወይም መጠኑን ይቀንሱ፤ ከዚያ እንደገና ያያይዙ።'],
], [4.6, 5.2, 6.7])

heading('11.12 ማጣቀሻ', 2)
heading('የፈቃድ ዓይነቶች', 3)
body('ሠራተኛ ሊጠይቃቸው የሚችላቸው የፈቃድ ዓይነቶች ሰባት ናቸው። የእያንዳንዱ ዓይነት የቀን ብዛትና የክፍያ ሁኔታ በተቋሙ በጸደቀው የፈቃድ ደንብ ይወሰናል፤ '
     'ለእርስዎ የሚመለከተው ቁጥር በ«የእኔ ፈቃድ» ገጽ ላይ በየካርዱ ይታያል።')
table(['የፈቃድ ዓይነት', 'ቀናት የሚቆጠሩበት መንገድ', 'ቀሪ ቀን ይያዝለታል?', 'በግማሽ ቀን', 'መጀመሪያ የሚወስነው', 'ማስረጃ'], [
    ['የዓመት ዕረፍት ፈቃድ', 'በሥራ ቀን', 'አዎ', 'ይቻላል', 'ቅርብ ኃላፊ', 'አያስፈልግም'],
    ['ልዩ ልዩ ፈቃድ', 'በሥራ ቀን', 'አዎ፤ ያልተወሰደ ቀን ወደ ቀጣዩ በጀት ዓመት አይተላለፍም', 'ይቻላል', 'ቅርብ ኃላፊ', 'አያስፈልግም'],
    ['የሕመም ፈቃድ', 'በቀን መቁጠሪያ ቀን', 'አይደለም', 'አይቻልም', 'የሰው ሀብት ክፍል', 'የሐኪም ማስረጃ ይያያዛል፤ በሥርዓቱ ግዴታ አይደለም'],
    ['የወሊድ ፈቃድ', 'በቀን መቁጠሪያ ቀን', 'አይደለም', 'አይቻልም', 'የሰው ሀብት ክፍል', 'ግዴታ ነው'],
    ['የአባትነት ፈቃድ', 'በሥራ ቀን', 'አይደለም', 'አይቻልም', 'የሰው ሀብት ክፍል', 'አያስፈልግም'],
    ['ደመወዝ የማይከፈልበት ፈቃድ', 'በቀን መቁጠሪያ ቀን', 'አይደለም', 'አይቻልም', 'ቅርብ ኃላፊ', 'አያስፈልግም'],
    ['ደመወዝ የሚከፈልበት ልዩ ፈቃድ', 'በሥራ ቀን', 'አይደለም', 'አይቻልም', 'የሰው ሀብት ክፍል', 'ግዴታ ነው'],
], [3.4, 2.6, 3.4, 1.9, 2.6, 2.6])

heading('የጥያቄ ሁኔታዎች', 3)
table(['ሁኔታ', 'ትርጉሙ', 'ከእርስዎ የሚጠበቀው'], [
    ['የቅርብ ኃላፊን ውሳኔ እየጠበቀ ነው', 'ጥያቄው ቀርቧል፤ ቅርብ ኃላፊዎ ገና አልወሰነም።', 'ይጠብቁ። በዚህ ጊዜ ጥያቄውን መሰረዝ ይችላሉ።'],
    ['የሰው ሀብት ክፍልን እየጠበቀ ነው', 'ቅርብ ኃላፊዎ አጽድቋል፤ የሰው ሀብት ክፍል ገና አላረጋገጠም።', 'ይጠብቁ።'],
    ['ጸድቋል', 'ፈቃዱ ተረጋግጧል።', 'በተፈቀደው ቀን ፈቃድዎን ይውሰዱ።'],
    ['ውድቅ ተደርጓል', 'ጥያቄው ተቀባይነት አላገኘም።', 'ጥያቄውን ከፍተው የተጻፈውን አስተያየት ያንብቡ፤ አስፈላጊ ከሆነ አዲስ ጥያቄ ያቅርቡ።'],
    ['ተሰርዟል', 'ጥያቄው በእርስዎ ወይም በሰው ሀብት ክፍል ተሰርዟል።', 'ቀናቱ ወደ ነፃ ቀናትዎ ተመልሰዋል፤ ምንም አይጠበቅብዎትም።'],
], [4.6, 5.8, 6.1])

doc.save(OUT)
print('saved', os.path.basename(OUT).encode('ascii', 'backslashreplace').decode())
