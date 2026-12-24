import json, os
from pptx import Presentation
from pptx.util import Inches, Pt
from pptx.dml.color import RGBColor
from pptx.enum.text import PP_ALIGN
from pptx.oxml.ns import qn

kit = os.path.dirname(os.path.abspath(__file__))
T = json.load(open(os.path.join(kit, 'textes.json'), encoding='utf-8'))
NUIT, ORANGE = RGBColor(0x10, 0x24, 0x3f), RGBColor(0xa8, 0x5a, 0x04)

for l, t in T.items():
    rtl = t['dir'] == 'rtl'
    prs = Presentation()
    prs.slide_width, prs.slide_height = Inches(13.333), Inches(7.5)

    def texte(s, x, y, w, h, lignes, taille=20, couleur=NUIT, gras=False):
        tf = s.shapes.add_textbox(Inches(x), Inches(y), Inches(w), Inches(h)).text_frame
        tf.word_wrap = True
        for i, ligne in enumerate(lignes):
            p = tf.paragraphs[0] if i == 0 else tf.add_paragraph()
            r = p.add_run()
            r.text, r.font.size, r.font.bold, r.font.color.rgb = ligne, Pt(taille), gras, couleur
            p.space_after = Pt(10)
            if rtl:
                p.alignment = PP_ALIGN.RIGHT
                p._p.get_or_add_pPr().set('rtl', '1')
                cs = r._r.get_or_add_rPr().makeelement(qn('a:cs'), {'typeface': 'Tahoma'})
                r._r.get_or_add_rPr().append(cs)

    def diapo(titre):
        s = prs.slides.add_slide(prs.slide_layouts[6])
        texte(s, 0.6, 0.35, 12.1, 1, [titre], 30, ORANGE, True)
        return s

    s = prs.slides.add_slide(prs.slide_layouts[6])
    s.shapes.add_picture(os.path.join(kit, '..', 'web', 'icon-512.png'), Inches(5.67), Inches(0.6), width=Inches(2))
    texte(s, 1, 3, 11.3, 1, ['Madar · مدار'], 44, NUIT, True)
    texte(s, 1, 4.3, 11.3, 1.6, [t['slogan']], 24)
    s = diapo('Madar')
    texte(s, 0.8, 1.6, 11.7, 1.2, [t['intro']], 20)
    texte(s, 0.8, 3, 11.7, 4, ['• ' + x for x in t['points']], 20)
    for cle, image in zip(t['points'], ['tournees', 'chauffeur', 'commandes', 'creances', 'stock']):
        s = diapo(cle)
        chemin = os.path.join(kit, 'captures', f'{l}-{image}.jpg')
        if image == 'chauffeur':
            s.shapes.add_picture(chemin, Inches(5.3), Inches(1.6), height=Inches(5.6))
        else:
            s.shapes.add_picture(chemin, Inches(2.4), Inches(1.6), height=Inches(5.4))
    s = diapo(t['cta'])
    s.shapes.add_picture(os.path.join(kit, 'qr.png'), Inches(5.4), Inches(2), width=Inches(2.5))
    texte(s, 1, 5, 11.3, 1.5, ['https://jawladev.com/#madar/essai', 'https://madar.jawladev.com · madar@jawladev.com'], 18)
    prs.save(os.path.join(kit, f'presentation-{l}.pptx'))
