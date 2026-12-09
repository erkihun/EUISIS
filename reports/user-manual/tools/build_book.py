import re
# -*- coding: utf-8 -*-
"""Builds the whole user manual (book one) as one A4 Word file.

Run from the repository root:
    python reports/user-manual/tools/build_book.py

The helpers, the page set-up and the chapters of Part B come from
build_part_b.py; the other parts are the part_*.py files beside it.
"""
import os

HERE = os.path.dirname(os.path.abspath(__file__))
with open(os.path.join(HERE, 'build_part_b.py'), encoding='utf-8') as f:
    PB = f.read()
PRE = PB.split('# ---------------------------------------------------------------------- cover')[0]
PART_B = PB.split('# ================================================================= chapter 8')[1].rsplit('\ndoc.save(OUT)', 1)[0]
PRE = PRE.replace("add(hp, 'ክፍል ለ፦ ለሠራተኛ', 9, True, BLUE, HEAD_FONT)", "add(hp, 'የተጠቃሚ መመሪያ', 9, True, BLUE, HEAD_FONT)")
exec(PRE)

OUT = os.path.join(ROOT, 'አገልጋይ-የተጠቃሚ-መመሪያ.docx')
DARK = RGBColor(0x22, 0x2B, 0x36)
C = WD_ALIGN_PARAGRAPH.CENTER

# (letter, title, reader, first chapter, last chapter, file or None for Part B)
PARTS = [
    ('ሀ', 'ለሁሉም ተጠቃሚ', 'ሥርዓቱን የሚጠቀም ማንኛውም ሰው', 1, 7, 'part_a_ch01_07.py'),
    ('ለ', 'ለሠራተኛ', '«ሠራተኛ» ሚና ያለው ሁሉ', 8, 19, None),
    ('ሐ', 'ለሥራ ክፍል ኃላፊ', 'በኃላፊነት መደብ ላይ የተመደበ ሠራተኛ', 20, 23, 'part_c_ch20_23.py'),
    ('መ', 'ለኮሚቴ አባል', 'የቅሬታ፣ የዲሲፕሊን ወይም የአፈጻጸም ይግባኝ ኮሚቴ አባል', 24, 27, 'part_d_ch24_27.py'),
    ('ሠ', 'ለሰው ሀብት ባለሙያ', 'የሰው ሀብት አስተዳደር ሥራ የሚሠራ ባለሙያ', 28, 39, 'part_e_ch28_39.py'),
    ('ረ', 'ለማህደር ባለሙያ', 'የሠራተኛ ማህደር የሚይዝ ባለሙያ', 40, 42, 'part_f_ch40_46.py'),
    ('ሰ', 'ለመዝገብ ቤት', 'ደብዳቤ የሚመዘግብ፣ የሚያዘጋጅ እና የሚልክ ሠራተኛ', 43, 46, 'part_f_ch40_46.py'),
    ('ሸ', 'ለተቋም ኃላፊ', 'የተቋም የበላይ ኃላፊ እና ምክትሎቹ', 47, 50, 'part_h_ch47_63.py'),
    ('ቀ', 'ለዕቅድ ባለሙያ', 'የዕቅድ፣ የአፈጻጸም እና የሪፖርት ባለሙያ', 51, 55, 'part_h_ch47_63.py'),
    ('በ', 'ለቢሮ ባለሙያ', 'የፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ ባለሙያ', 56, 61, 'part_h_ch47_63.py'),
    ('ተ', 'ለከተማ አመራር', 'የከተማ አስተዳደሩ አመራር', 62, 63, 'part_h_ch47_63.py'),
    ('ቸ', 'ለተቋም አስተዳዳሪ', '«የተቋም አስተዳዳሪ» ሚና ያለው ተጠቃሚ', 64, 69, 'part_l_ch64_84.py'),
    ('ኀ', 'ለቢሮ አስተዳዳሪ', 'ለከተማው በሙሉ ቅንብር የሚያዘጋጅ የቢሮ አስተዳዳሪ', 70, 76, 'part_l_ch64_84.py'),
    ('ነ', 'ለሥርዓት አስተዳዳሪ', '«የሥርዓት አስተዳዳሪ» ሚና ያለው ተጠቃሚ', 77, 82, 'part_l_ch64_84.py'),
    ('አባሪ', 'ማጣቀሻ', 'ሁሉም አንባቢ', 83, 84, 'part_l_ch64_84.py'),
]
MARK = re.compile(r'^# =+ chapter (\d+)\s*$', re.M)


def plabel(p):
    return ('%s፦ %s' if p[0] == 'አባሪ' else 'ክፍል %s፦ %s') % (p[0], p[1])
CHAPTERS = {
    1: 'ስለዚህ መመሪያ', 2: 'አገልጋይ እንዴት ይሠራል', 3: 'ወደ ሥርዓቱ መግባት እና መለያን መጠበቅ', 4: 'የገጹ አቀማመጥ',
    5: 'ማሳወቂያዎች', 6: 'የእኔ መገለጫ', 7: 'እርዳታ ማግኘት',
    8: 'የእኔ ዳሽቦርድ', 9: 'ዕለታዊ የሥራ እንቅስቃሴ', 10: 'የመስክ ሥራ', 11: 'ፈቃድ', 12: 'መገኘት', 13: 'አፈጻጸም እና ምዘና',
    14: 'ደመወዝ እና ጥቅማ ጥቅም', 15: 'የሥራ ልምድ ማስረጃ', 16: 'ዝውውር እና ክፍት የሥራ መደብ', 17: 'ቅሬታ ማቅረብ',
    18: 'የዲሲፕሊን ጉዳይ', 19: 'መልዕክት እና ማስታወቂያ',
    20: 'የእኔ ቡድን', 21: 'ዕለታዊ እንቅስቃሴን መገምገም', 22: 'የቡድኑን ጥያቄዎች መወሰን', 23: 'የቡድኑን አፈጻጸም መምራት',
}
for _f in sorted(set(p[5] for p in PARTS if p[5])):
    for _n, _t in re.findall(r"^chapter\((\d+), '([^']*)'\)", open(os.path.join(HERE, _f), encoding='utf-8').read(), re.M):
        CHAPTERS[int(_n)] = _t
EXTRA = os.path.join(HERE, 'book_parts.py')
if os.path.exists(EXTRA):
    exec(open(EXTRA, encoding='utf-8').read())   # may extend PARTS and CHAPTERS

# ---------------------------------------------------------------------- cover
para(after=70)
para('አገልጋይ', 44, True, BLUE, HEAD_FONT, C, after=4)
para('የተቀናጀ የሠራተኛ አስተዳደርና አገልግሎት ሥርዓት', 16, True, DARK, HEAD_FONT, C, after=40)
para('የተጠቃሚ መመሪያ', 30, True, ORANGE, HEAD_FONT, C, after=10)
para('ለተጠቃሚዎች እና ለአስተዳዳሪዎች', 20, True, BLUE, HEAD_FONT, C, after=6)
para('ከምዕራፍ 1 እስከ ምዕራፍ %d' % PARTS[-1][4], 13, False, GREY, HEAD_FONT, C, after=150)
para('የአዲስ አበባ ከተማ አስተዳደር', 14, True, DARK, HEAD_FONT, C, after=2)
para('ፐብሊክ ሰርቪስና የሰው ሀብት ልማት ቢሮ', 14, True, DARK, HEAD_FONT, C, after=14)
para('ረቂቅ እትም 0.5 · ኅዳር 2019 ዓ.ም', 11, False, GREY, HEAD_FONT, C)
page_break()

heading('የእኔ የሥራ ድርሻ፣ የእኔ ምዕራፎች', 2)
body('ሁሉም አንባቢ ከክፍል ሀ ይጀምራል። ከዚያ በኋላ የሚያነቡት የሥራ ድርሻዎን የሚመለከተውን ክፍል ነው። አንድ ሰው ከአንድ በላይ የሥራ ድርሻ ሊኖረው ይችላል፤ ለምሳሌ የሥራ ክፍል ኃላፊ ሠራተኛም ነው፤ ስለዚህ ክፍል ለ እና ክፍል ሐ ሁለቱም ይመለከቱታል።')
table(['የሥራ ድርሻዎ', 'የሚያነቡት ክፍል', 'ምዕራፎች'],
      [[p[2], plabel(p), 'ከ%d እስከ %d' % (p[3], p[4])] for p in PARTS], [6.3, 6.4, 3.8])

heading('ማውጫ', 2)
for p in PARTS:
    pp = para(before=8, after=2)
    add(pp, plabel(p), 12, True, BLUE, HEAD_FONT)
    table(['ምዕራፍ', 'ርዕስ'], [[str(n), CHAPTERS[n]] for n in range(p[3], p[4] + 1)], [2.2, 14.3])
page_break()


def part(letter, title, reader, first, last):
    """A divider page that opens a part."""
    if CH[0]:
        page_break()
    para(after=150)
    para(letter if letter == 'አባሪ' else 'ክፍል %s' % letter, 40, True, ORANGE, HEAD_FONT, C, after=10)
    para(title, 28, True, BLUE, HEAD_FONT, C, after=30)
    para('ለማን፦ ' + reader, 13, False, DARK, HEAD_FONT, C, after=6)
    para('ከምዕራፍ %d እስከ ምዕራፍ %d' % (first, last), 13, False, GREY, HEAD_FONT, C)
    CH[0] = -1      # the next chapter() starts on a new page


DONE = set()
for letter, title, reader, first, last, fname in PARTS:
    part(letter, title, reader, first, last)
    if fname is None:
        exec('chapter(8, ' + PART_B.split('chapter(8, ', 1)[1])
    else:
        src = open(os.path.join(HERE, fname), encoding='utf-8').read()
        bits = MARK.split(src)
        if fname not in DONE:
            exec(bits[0])
            DONE.add(fname)
        for i in range(1, len(bits), 2):
            if first <= int(bits[i]) <= last:
                exec(bits[i + 1])

doc.save(OUT)
print('saved')
