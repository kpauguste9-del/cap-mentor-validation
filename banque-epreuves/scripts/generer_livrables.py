#!/usr/bin/env python3
"""Génère le classeur Excel, le catalogue HTML autonome et le guide DOCX."""
from __future__ import annotations

import csv
import html
import json
import re
from collections import Counter
from pathlib import Path

from openpyxl import Workbook, load_workbook
from openpyxl.chart import BarChart, Reference
from openpyxl.formatting.rule import FormulaRule
from openpyxl.styles import Alignment, Border, Font, PatternFill, Side
from openpyxl.worksheet.table import Table, TableStyleInfo
from openpyxl.utils import get_column_letter
from docx import Document
from docx.enum.section import WD_SECTION
from docx.enum.table import WD_CELL_VERTICAL_ALIGNMENT, WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH, WD_BREAK
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Cm, Inches, Pt, RGBColor

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "donnees"
records = json.loads((DATA / "catalogue.json").read_text(encoding="utf-8"))
sources = json.loads((DATA / "sources.json").read_text(encoding="utf-8"))
DATE = "8 novembre 2026"

NAVY = "16324F"
BLUE = "1F6F8B"
TEAL = "1B998B"
GOLD = "E9B949"
LIGHT = "EDF4F7"
PALE_GREEN = "E7F5EF"
PALE_GOLD = "FFF6DC"
PALE_RED = "FDEBEC"
GRAY = "5D6873"
WHITE = "FFFFFF"

count = len(records)
count_massignon = sum("Massignon" in r["source"] for r in records)
count_national = sum(r["type_epreuve"] == "Examen national" for r in records)
count_regional = sum(r["type_epreuve"] == "Examen régional" for r in records)
count_sources = len(set(r["source"] for r in records))

# ---------------------------------------------------------------------------
# CLASSEUR EXCEL
# ---------------------------------------------------------------------------
wb = Workbook()
ws = wb.active
ws.title = "LISEZ-MOI"
wb.properties.title = "Banque centralisée d’épreuves de mathématiques — Lycée Maroc"
wb.properties.subject = "Catalogue de liens publics et outils pour enseignants"
wb.properties.creator = "Catalogue pédagogique — collecte du 8 novembre 2026"
wb.properties.description = "Index initial non exhaustif. Vérifier chaque document avant utilisation."

thin = Side(style="thin", color="D6E0E5")
border = Border(left=thin, right=thin, top=thin, bottom=thin)


def style_title(sheet, title, subtitle, end_col=8):
    sheet.merge_cells(start_row=1, start_column=1, end_row=1, end_column=end_col)
    c = sheet.cell(1, 1, title)
    c.font = Font(name="Aptos Display", size=20, bold=True, color=WHITE)
    c.fill = PatternFill("solid", fgColor=NAVY)
    c.alignment = Alignment(vertical="center")
    sheet.row_dimensions[1].height = 42
    sheet.merge_cells(start_row=2, start_column=1, end_row=2, end_column=end_col)
    c = sheet.cell(2, 1, subtitle)
    c.font = Font(name="Aptos", size=10, italic=True, color=GRAY)
    c.alignment = Alignment(wrap_text=True, vertical="center")
    sheet.row_dimensions[2].height = 32


def section_row(sheet, row, text, end_col=8):
    sheet.merge_cells(start_row=row, start_column=1, end_row=row, end_column=end_col)
    c = sheet.cell(row, 1, text)
    c.font = Font(name="Aptos", size=12, bold=True, color=WHITE)
    c.fill = PatternFill("solid", fgColor=BLUE)
    c.alignment = Alignment(vertical="center")
    sheet.row_dimensions[row].height = 25


def write_block(sheet, start_row, lines, end_col=8):
    row = start_row
    for text, bold, fill in lines:
        sheet.merge_cells(start_row=row, start_column=1, end_row=row, end_column=end_col)
        c = sheet.cell(row, 1, text)
        c.font = Font(name="Aptos", size=10, bold=bold, color=NAVY if bold else "222222")
        c.alignment = Alignment(wrap_text=True, vertical="top")
        if fill:
            c.fill = PatternFill("solid", fgColor=fill)
        c.border = border
        sheet.row_dimensions[row].height = max(24, 16 * (1 + len(text) // 135))
        row += 1
    return row


style_title(ws, "BANQUE DE MATHÉMATIQUES — LYCÉE MAROC", f"Catalogue initial de {count} liens • collecte du {DATE} • cursus marocain et archives Louis Massignon", 8)
row = 4
section_row(ws, row, "1. Ce que contient ce classeur", 8)
row += 1
row = write_block(ws, row, [
    (f"• {count} fiches d’évaluations, avec filtres et liens vers les documents ou leurs pages sources.", False, LIGHT),
    (f"• {count_national} liens classés comme examens nationaux et {count_regional} comme examens régionaux.", False, ""),
    (f"• {count_massignon} documents d’archives rattachés à Louis Massignon (seconde du cursus français).", False, LIGHT),
    ("• Une feuille Sources, une Couverture statistique, une Grille de conception et un Suivi d’utilisation.", False, ""),
    ("Ce classeur centralise des LIENS et des MÉTADONNÉES. Il ne prétend pas contenir toutes les épreuves de tous les lycées du Maroc.", True, PALE_GOLD),
], 8)
row += 1
section_row(ws, row, "2. Règles de confiance et d’utilisation", 8)
row += 1
row = write_block(ws, row, [
    ("1) Ouvrir le sujet et vérifier : niveau, filière, année, langue, chapitre, durée, barème et programme en vigueur.", False, ""),
    ("2) « Officiel signalé » signifie que la source présente le document comme une épreuve officielle ; la page est une source secondaire, pas une certification par ce classeur.", False, LIGHT),
    ("3) Un corrigé publié par un enseignant ou une plateforme est une proposition de correction, sauf preuve contraire.", False, ""),
    ("4) « Non indiqué » et « À vérifier » sont volontaires : il ne faut pas inventer l’établissement, l’année ou le caractère officiel.", False, LIGHT),
    ("5) Des doublons inter-sources sont possibles. Avant de télécharger plusieurs versions, comparer les titres, années, filières et contenus.", False, ""),
    ("6) Respecter les droits d’utilisation, conserver la source, ne pas retirer les mentions d’auteur et anonymiser toute copie d’élève.", False, LIGHT),
], 8)
row += 1
section_row(ws, row, "3. Organisation recommandée dans Google Drive", 8)
row += 1
row = write_block(ws, row, [
    ("01_CURSUS_MAROCAIN / TC / 1BAC / 2BAC → filière → année → type d’évaluation", False, ""),
    ("02_CURSUS_FRANCAIS / Louis_Massignon / Seconde / 2015-2016", False, LIGHT),
    ("03_REFERENTIELS_OFFICIELS • 04_CORRIGES • 05_EPREUVES_ADAPTEES • 99_A_TRIER", False, ""),
    ("Nom de fichier conseillé : CURSUS_Niveau_Filiere_Type_Annee_Semestre_Etablissement_V01.ext", True, PALE_GREEN),
], 8)
row += 1
section_row(ws, row, "4. Routine mensuelle", 8)
row += 1
write_block(ws, row, [
    ("Ajouter les nouveaux liens → dédoublonner → lire le sujet → compléter les thèmes et la langue → vérifier le corrigé → tester l’épreuve → renseigner le suivi.", False, LIGHT),
    ("Priorité pédagogique : commencer par le niveau réellement enseigné, puis sélectionner 3 à 5 sujets par chapitre plutôt que télécharger toute la banque.", True, PALE_GREEN),
], 8)
for col in range(1, 9):
    ws.column_dimensions[get_column_letter(col)].width = 16
ws.sheet_view.showGridLines = False
ws.freeze_panes = "A4"

# Feuille principale
ws = wb.create_sheet("Épreuves")
headers = [
    ("ID", "id"), ("Titre", "titre"), ("Cursus", "cursus"), ("Niveau", "niveau"),
    ("Filière", "filiere"), ("Type d’épreuve", "type_epreuve"), ("Année / session", "annee"),
    ("Semestre", "semestre"), ("Session", "session"), ("Région", "region"),
    ("Établissement", "etablissement"), ("Secteur", "secteur"), ("Thèmes", "themes"),
    ("Corrigé — état", "corrige"), ("Durée", "duree"), ("Langue", "langue"),
    ("Statut du document", "statut"), ("Source", "source"), ("Fiche", "url"),
    ("Sujet / PDF", "lien_sujet"), ("Lien corrigé", "lien_corrige"),
    ("Page source", "source_page"), ("Date collecte", "date_collecte"),
    ("Contrôle qualité", "qualite"), ("Notes", "notes"),
]
for c, (label, _) in enumerate(headers, 1):
    cell = ws.cell(1, c, label)
    cell.font = Font(name="Aptos", bold=True, color=WHITE)
    cell.fill = PatternFill("solid", fgColor=NAVY)
    cell.alignment = Alignment(wrap_text=True, vertical="center")
    cell.border = border
ws.row_dimensions[1].height = 38
for r_idx, record in enumerate(records, 2):
    for c_idx, (label, key) in enumerate(headers, 1):
        value = record.get(key, "")
        cell = ws.cell(r_idx, c_idx)
        if key in {"url", "lien_sujet", "lien_corrige", "source_page"}:
            display = {"url": "Ouvrir", "lien_sujet": "Sujet", "lien_corrige": "Corrigé", "source_page": "Source"}[key]
            cell.value = display if value else "—"
            if value:
                cell.hyperlink = value
                cell.style = "Hyperlink"
        else:
            cell.value = value
            if key == "titre" and record.get("url"):
                cell.hyperlink = record["url"]
                cell.font = Font(name="Aptos", size=9, color=BLUE, underline="single")
        cell.alignment = Alignment(wrap_text=True, vertical="top")
        cell.border = border
        if key not in {"titre"}:
            cell.font = Font(name="Aptos", size=9, color="222222") if not cell.hyperlink else Font(name="Aptos", size=9, color=BLUE, underline="single")
        if r_idx % 2 == 0:
            cell.fill = PatternFill("solid", fgColor="F6F9FA")
    ws.row_dimensions[r_idx].height = 45
widths = [16, 48, 24, 15, 30, 28, 18, 16, 18, 25, 32, 28, 35, 34, 16, 24, 45, 25, 12, 12, 12, 12, 15, 48, 45]
for idx, width in enumerate(widths, 1):
    ws.column_dimensions[get_column_letter(idx)].width = width
ws.freeze_panes = "G2"
ws.auto_filter.ref = f"A1:Y{len(records)+1}"
table = Table(displayName="TableEpreuves", ref=f"A1:Y{len(records)+1}")
table.tableStyleInfo = TableStyleInfo(name="TableStyleMedium2", showFirstColumn=False, showLastColumn=False, showRowStripes=True, showColumnStripes=False)
ws.add_table(table)
ws.sheet_view.zoomScale = 75
# Signalement visuel des lignes nécessitant une vérification et des corrigés repérés.
ws.conditional_formatting.add(f"Q2:Q{len(records)+1}", FormulaRule(formula=['ISNUMBER(SEARCH("officialité non établie",Q2))'], fill=PatternFill("solid", fgColor=PALE_GOLD)))
ws.conditional_formatting.add(f"N2:N{len(records)+1}", FormulaRule(formula=['ISNUMBER(SEARCH("disponible",N2))'], fill=PatternFill("solid", fgColor=PALE_GREEN)))

# Couverture
ws = wb.create_sheet("Couverture")
style_title(ws, "COUVERTURE DU CORPUS", "Comptages des liens indexés — ne constituent pas une mesure d’exhaustivité nationale", 12)
summary_blocks = [
    ("Par niveau", Counter(r["niveau"] for r in records)),
    ("Par type d’épreuve", Counter(r["type_epreuve"] for r in records)),
    ("Par source", Counter(r["source"] for r in records)),
    ("Par filière", Counter(r["filiere"] for r in records)),
]
positions = [(4, 1), (4, 5), (22, 1), (22, 5)]
for (title, counts), (start_row, start_col) in zip(summary_blocks, positions):
    ws.cell(start_row, start_col, title).font = Font(name="Aptos", size=13, bold=True, color=NAVY)
    ws.cell(start_row + 1, start_col, "Catégorie").font = Font(bold=True, color=WHITE)
    ws.cell(start_row + 1, start_col + 1, "Nombre").font = Font(bold=True, color=WHITE)
    for c in [start_col, start_col + 1]:
        ws.cell(start_row + 1, c).fill = PatternFill("solid", fgColor=BLUE)
    for i, (key, value) in enumerate(sorted(counts.items(), key=lambda x: (-x[1], x[0])), start_row + 2):
        ws.cell(i, start_col, key).border = border
        ws.cell(i, start_col + 1, value).border = border
        ws.cell(i, start_col).alignment = Alignment(wrap_text=True)
    ws.column_dimensions[get_column_letter(start_col)].width = 45
    ws.column_dimensions[get_column_letter(start_col + 1)].width = 14
# Graphique des niveaux
chart = BarChart()
chart.title = "Répartition par niveau"
chart.y_axis.title = "Nombre de liens"
chart.x_axis.title = "Niveau"
data = Reference(ws, min_col=2, min_row=5, max_row=9)
cats = Reference(ws, min_col=1, min_row=6, max_row=9)
chart.add_data(data, titles_from_data=True)
chart.set_categories(cats)
chart.height = 7
chart.width = 13
chart.legend = None
ws.add_chart(chart, "I4")
ws.sheet_view.showGridLines = False

# Sources
ws = wb.create_sheet("Sources")
source_headers = [("Source", "source"), ("Nature", "nature"), ("Intégration au catalogue", "integration"), ("Fiabilité / précaution", "fiabilite"), ("Lien", "url"), ("Vérifié le", "date_verification"), ("Notes", "notes")]
for c, (label, _) in enumerate(source_headers, 1):
    cell = ws.cell(1, c, label)
    cell.font = Font(bold=True, color=WHITE)
    cell.fill = PatternFill("solid", fgColor=NAVY)
    cell.alignment = Alignment(wrap_text=True)
for r_idx, source in enumerate(sources, 2):
    for c_idx, (_, key) in enumerate(source_headers, 1):
        cell = ws.cell(r_idx, c_idx, source.get(key, ""))
        cell.alignment = Alignment(wrap_text=True, vertical="top")
        cell.border = border
        if key == "url" and source.get(key):
            cell.hyperlink = source[key]
            cell.value = "Ouvrir la source"
            cell.style = "Hyperlink"
    ws.row_dimensions[r_idx].height = 48
for i, width in enumerate([42, 35, 48, 48, 20, 16, 55], 1):
    ws.column_dimensions[get_column_letter(i)].width = width
ws.freeze_panes = "A2"
ws.auto_filter.ref = f"A1:G{len(sources)+1}"
source_table = Table(displayName="TableSources", ref=f"A1:G{len(sources)+1}")
source_table.tableStyleInfo = TableStyleInfo(name="TableStyleMedium2", showRowStripes=True)
ws.add_table(source_table)

# Grille de conception d'une épreuve
ws = wb.create_sheet("Grille_conception")
style_title(ws, "GRILLE DE CONCEPTION D’UNE ÉPREUVE", "À dupliquer pour chaque contrôle. Les pourcentages et la durée doivent respecter les consignes de l’établissement et le programme officiel.", 10)
labels = ["Classe / groupe", "Filière", "Type d’évaluation", "Date", "Durée prévue", "Chapitre(s)", "Référentiel consulté", "Enseignant"]
for i, label in enumerate(labels, 4):
    ws.cell(i, 1, label).font = Font(bold=True, color=NAVY)
    ws.cell(i, 1).fill = PatternFill("solid", fgColor=LIGHT)
    ws.cell(i, 1).border = border
    ws.merge_cells(start_row=i, start_column=2, end_row=i, end_column=5)
    ws.cell(i, 2).border = border
matrix_row = 14
matrix_headers = ["Exercice / question", "Chapitre", "Compétence visée", "Niveau cognitif", "Points", "Temps estimé (min)", "Corrigé rédigé", "Erreurs possibles", "Remédiation", "Validation collègue"]
for c, label in enumerate(matrix_headers, 1):
    cell = ws.cell(matrix_row, c, label)
    cell.font = Font(bold=True, color=WHITE)
    cell.fill = PatternFill("solid", fgColor=BLUE)
    cell.alignment = Alignment(wrap_text=True)
    cell.border = border
for r in range(matrix_row + 1, matrix_row + 13):
    for c in range(1, 11):
        cell = ws.cell(r, c)
        cell.border = border
        cell.alignment = Alignment(wrap_text=True, vertical="top")
    ws.row_dimensions[r].height = 40
sum_row = matrix_row + 13
ws.cell(sum_row, 4, "TOTAUX").font = Font(bold=True, color=NAVY)
ws.cell(sum_row, 5, f"=SUM(E{matrix_row+1}:E{sum_row-1})")
ws.cell(sum_row, 6, f"=SUM(F{matrix_row+1}:F{sum_row-1})")
for c in range(1, 11):
    ws.cell(sum_row, c).fill = PatternFill("solid", fgColor=PALE_GREEN)
    ws.cell(sum_row, c).border = border
check_row = sum_row + 3
section_row(ws, check_row, "Checklist avant impression", 10)
checks = [
    "☐ Le sujet correspond au programme et aux notions réellement enseignées.",
    "☐ Toutes les données, figures, unités et notations sont correctes et lisibles.",
    "☐ Le total des points et le temps estimé sont cohérents.",
    "☐ J’ai résolu le sujet entièrement, sans regarder le corrigé source.",
    "☐ Le corrigé et le barème acceptent les méthodes alternatives valides.",
    "☐ Une relecture par un collègue a été réalisée si possible.",
    "☐ Les consignes de calculatrice, documents et matériel sont explicites.",
    "☐ La remédiation après l’évaluation est prévue.",
]
for i, text in enumerate(checks, check_row + 1):
    ws.merge_cells(start_row=i, start_column=1, end_row=i, end_column=10)
    ws.cell(i, 1, text).alignment = Alignment(wrap_text=True)
    ws.cell(i, 1).border = border
    ws.row_dimensions[i].height = 25
for i, width in enumerate([22, 24, 32, 24, 12, 20, 18, 34, 34, 22], 1):
    ws.column_dimensions[get_column_letter(i)].width = width
ws.sheet_view.showGridLines = False

# Suivi d'utilisation
ws = wb.create_sheet("Suivi_utilisation")
follow_headers = ["Date", "ID épreuve", "Classe", "Objectif", "Sujet adapté ?", "Barème testé ?", "Durée réelle", "Taux de réussite", "Erreurs fréquentes", "Remédiation réalisée", "À réutiliser / modifier"]
for c, label in enumerate(follow_headers, 1):
    cell = ws.cell(1, c, label)
    cell.font = Font(bold=True, color=WHITE)
    cell.fill = PatternFill("solid", fgColor=NAVY)
    cell.alignment = Alignment(wrap_text=True)
for r in range(2, 52):
    for c in range(1, len(follow_headers) + 1):
        ws.cell(r, c).border = border
        ws.cell(r, c).alignment = Alignment(wrap_text=True, vertical="top")
    ws.row_dimensions[r].height = 38
for i, width in enumerate([15, 18, 18, 30, 18, 18, 16, 18, 45, 40, 35], 1):
    ws.column_dimensions[get_column_letter(i)].width = width
ws.freeze_panes = "A2"
ws.auto_filter.ref = "A1:K51"

xlsx_path = ROOT / "Index_epreuves_maths_Maroc.xlsx"
wb.save(xlsx_path)

# ---------------------------------------------------------------------------
# GUIDE DOCX
# ---------------------------------------------------------------------------
doc = Document()
section = doc.sections[0]
section.top_margin = Cm(1.8)
section.bottom_margin = Cm(1.7)
section.left_margin = Cm(2.0)
section.right_margin = Cm(2.0)

styles = doc.styles
styles["Normal"].font.name = "Aptos"
styles["Normal"].font.size = Pt(10.5)
styles["Normal"].paragraph_format.space_after = Pt(6)
styles["Normal"].paragraph_format.line_spacing = 1.12
for name, size, color in [("Title", 30, NAVY), ("Heading 1", 20, NAVY), ("Heading 2", 14, BLUE), ("Heading 3", 11, TEAL)]:
    styles[name].font.name = "Aptos Display"
    styles[name].font.size = Pt(size)
    styles[name].font.color.rgb = RGBColor.from_string(color)
    styles[name].font.bold = True
styles["Heading 1"].paragraph_format.space_before = Pt(14)
styles["Heading 1"].paragraph_format.space_after = Pt(8)
styles["Heading 2"].paragraph_format.space_before = Pt(10)
styles["Heading 2"].paragraph_format.space_after = Pt(5)

# En-tête et pied de page
header = section.header.paragraphs[0]
header.text = "BANQUE DE MATHÉMATIQUES • LYCÉE MAROC"
header.style = styles["Caption"]
header.alignment = WD_ALIGN_PARAGRAPH.RIGHT
footer = section.footer.paragraphs[0]
footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
run = footer.add_run("Guide du professeur débutant  •  ")
fld = OxmlElement("w:fldSimple")
fld.set(qn("w:instr"), "PAGE")
run._r.addnext(fld)


def shade_cell(cell, color):
    tc_pr = cell._tc.get_or_add_tcPr()
    shd = OxmlElement("w:shd")
    shd.set(qn("w:fill"), color)
    tc_pr.append(shd)


def add_hyperlink(paragraph, text, url, color=BLUE):
    part = paragraph.part
    rid = part.relate_to(url, "http://schemas.openxmlformats.org/officeDocument/2006/relationships/hyperlink", is_external=True)
    hyperlink = OxmlElement("w:hyperlink")
    hyperlink.set(qn("r:id"), rid)
    new_run = OxmlElement("w:r")
    r_pr = OxmlElement("w:rPr")
    c = OxmlElement("w:color")
    c.set(qn("w:val"), color)
    r_pr.append(c)
    u = OxmlElement("w:u")
    u.set(qn("w:val"), "single")
    r_pr.append(u)
    new_run.append(r_pr)
    t = OxmlElement("w:t")
    t.text = text
    new_run.append(t)
    hyperlink.append(new_run)
    paragraph._p.append(hyperlink)
    return hyperlink


def p(text="", bold=False, italic=False, align=None):
    paragraph = doc.add_paragraph()
    run = paragraph.add_run(text)
    run.bold = bold
    run.italic = italic
    if align is not None:
        paragraph.alignment = align
    return paragraph


def bullets(items, level=0):
    for item in items:
        paragraph = doc.add_paragraph(style="List Bullet" if level == 0 else "List Bullet 2")
        paragraph.add_run(item)


def numbered(items):
    for item in items:
        paragraph = doc.add_paragraph(style="List Number")
        paragraph.add_run(item)


def note(title, text, color=PALE_GOLD):
    table = doc.add_table(rows=1, cols=1)
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    cell = table.cell(0, 0)
    shade_cell(cell, color)
    cell.vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.CENTER
    paragraph = cell.paragraphs[0]
    run = paragraph.add_run(title + " — ")
    run.bold = True
    paragraph.add_run(text)
    doc.add_paragraph().paragraph_format.space_after = Pt(0)


def table(headers, rows, widths=None):
    t = doc.add_table(rows=1, cols=len(headers))
    t.style = "Table Grid"
    t.alignment = WD_TABLE_ALIGNMENT.CENTER
    for i, h in enumerate(headers):
        cell = t.rows[0].cells[i]
        cell.text = h
        shade_cell(cell, NAVY)
        for run in cell.paragraphs[0].runs:
            run.font.color.rgb = RGBColor(255, 255, 255)
            run.bold = True
            run.font.size = Pt(9)
    for row_data in rows:
        cells = t.add_row().cells
        for i, value in enumerate(row_data):
            cells[i].text = str(value)
            cells[i].vertical_alignment = WD_CELL_VERTICAL_ALIGNMENT.TOP
            for paragraph in cells[i].paragraphs:
                for run in paragraph.runs:
                    run.font.size = Pt(9)
    if widths:
        for row in t.rows:
            for i, width in enumerate(widths):
                row.cells[i].width = Cm(width)
    doc.add_paragraph().paragraph_format.space_after = Pt(0)
    return t

# Couverture
p("BANQUE D’ÉPREUVES DE MATHÉMATIQUES", bold=True, align=WD_ALIGN_PARAGRAPH.CENTER)
title = doc.add_paragraph(style="Title")
title.alignment = WD_ALIGN_PARAGRAPH.CENTER
title.add_run("Guide pratique du\nprofesseur débutant")
p("Lycées publics et privés du Maroc • Cursus marocain • Archives Louis Massignon", italic=True, align=WD_ALIGN_PARAGRAPH.CENTER)
doc.add_paragraph()
table(["Repère", "Contenu de cette édition"], [
    ("Catalogue", f"{count} liens d’évaluations indexés"),
    ("Examens", f"{count_national} liens nationaux • {count_regional} liens régionaux"),
    ("Louis Massignon", f"{count_massignon} documents d’archives de seconde, cursus français"),
    ("Outils associés", "Catalogue HTML • Index Excel • grille de conception • suivi d’utilisation"),
    ("Date de collecte", DATE),
], widths=[4, 12])
note("Point essentiel", "Cette collection est une base de travail non exhaustive. Le meilleur réflexe n’est pas de tout télécharger, mais de choisir, vérifier, adapter et exploiter quelques sujets pertinents.", PALE_GREEN)
p("Version 1.0 — Document de travail à faire valider par le coordonnateur, le chef d’établissement ou un enseignant expérimenté.", italic=True, align=WD_ALIGN_PARAGRAPH.CENTER)
doc.add_page_break()

# Sommaire manuel
doc.add_heading("Sommaire", level=1)
for item in [
    "1. Comprendre le périmètre et les limites de la banque",
    "2. Démarrer : les sept réflexes du premier mois",
    "3. Construire sa progression avant de choisir les épreuves",
    "4. Choisir et adapter un sujet sans piéger les élèves",
    "5. Concevoir une évaluation équilibrée",
    "6. Préparer le corrigé et le barème",
    "7. Exploiter les résultats et organiser la remédiation",
    "8. Utiliser la banque et maintenir le classement",
    "9. Cas particulier : lycée Louis Massignon",
    "10. Droits, confidentialité et qualité documentaire",
    "11. Plan d’action sur quatre semaines",
    "12. Fiches pratiques et références",
]:
    p(item)
note("Raccourci", "Si vous ne lisez qu’une chose : partez du programme officiel et de votre progression, lisez entièrement le sujet, résolvez-le, testez le temps, rédigez le barème, puis prévoyez la remédiation.", LIGHT)

# 1
doc.add_heading("1. Comprendre le périmètre et les limites de la banque", level=1)
p("La banque rassemble des liens publics vers des contrôles, devoirs maison, devoirs surveillés, tests diagnostiques, examens blancs, olympiades et examens officiels signalés par des plateformes secondaires. Elle sert à documenter le travail de l’enseignant ; elle ne remplace ni les textes officiels, ni la concertation avec l’équipe pédagogique.")
doc.add_heading("1.1 Deux cursus à ne jamais mélanger", level=2)
table(["Cursus", "Niveaux repérés dans la banque", "Précaution"], [
    ("Marocain", "Tronc commun, 1ère Bac, 2ème Bac ; plusieurs filières", "Vérifier la filière exacte, la langue, le programme et le cadre de référence de l’année."),
    ("Français — Louis Massignon", "Seconde ; devoirs flash et devoirs surveillés", "La seconde française ne correspond pas au tronc commun marocain. Vérifier aussi l’ancienneté du programme."),
], widths=[3.5, 5.5, 7])
doc.add_heading("1.2 Ce que signifient les champs de l’index", level=2)
bullets([
    "« Épreuve officielle signalée — source secondaire » : la plateforme présente le sujet comme officiel ; il faut contrôler son en-tête et son année.",
    "« Document/modèle — officialité non établie » : utiliser le document comme ressource d’entraînement ou d’inspiration, pas comme preuve d’une attente institutionnelle.",
    "« Corrigé disponible » : un lien de correction existe ; sa qualité et son caractère officiel restent à vérifier.",
    "« Non indiqué » ou « À vérifier » : l’information n’était pas suffisamment fiable pour être renseignée automatiquement.",
    "« Qualité » : explique comment les métadonnées ont été obtenues et ce qu’il faut contrôler.",
])
note("Limite de couverture", "Les établissements privés publient rarement toutes leurs évaluations. Un recensement national réellement exhaustif nécessite des partenariats avec les établissements, les enseignants, les AREF et les associations professionnelles.")

# 2
doc.add_heading("2. Démarrer : les sept réflexes du premier mois", level=1)
numbered([
    "Choisir une seule classe prioritaire pour apprendre à exploiter la banque.",
    "Obtenir le programme, les orientations et le calendrier de l’établissement auprès des sources officielles ou de l’administration.",
    "Faire un court diagnostic : prérequis, calcul, lecture d’une consigne, raisonnement et rédaction.",
    "Écrire une progression réaliste avec les notions effectivement enseignées et les dates d’évaluation.",
    "Constituer un dossier de trois à cinq sujets par chapitre : un accès aux notions, un sujet intermédiaire et un sujet de synthèse.",
    "Faire relire au moins les premières évaluations par un collègue expérimenté.",
    "Après chaque épreuve, noter les erreurs observées et la remédiation réellement réalisée.",
])
doc.add_heading("2.1 Le dossier minimal du professeur", level=2)
bullets([
    "Référentiels et documents officiels à jour ;",
    "progression annuelle et séquences hebdomadaires ;",
    "sujets sélectionnés et leurs sources ;",
    "versions adaptées, corrigés et barèmes ;",
    "grille d’analyse des résultats ;",
    "exercices de remédiation et traces de revalidation.",
])

# 3
doc.add_heading("3. Construire sa progression avant de choisir les épreuves", level=1)
p("Une banque d’épreuves est plus utile lorsqu’elle suit une progression. Pour chaque chapitre, écrire les apprentissages attendus avant de rechercher un contrôle.")
table(["Élément", "Question à se poser", "Trace à conserver"], [
    ("Prérequis", "Que doivent déjà savoir faire les élèves ?", "Diagnostic court et exercices de réactivation"),
    ("Objectifs", "Quelles notions, méthodes et compétences seront évaluables ?", "3 à 6 objectifs observables par séquence"),
    ("Progression", "Dans quel ordre les difficultés seront-elles introduites ?", "Séances, exercices et estimation du temps"),
    ("Évaluation", "Quelle preuve permettra de vérifier chaque objectif ?", "Tableau de spécification des questions"),
    ("Remédiation", "Que faire si un objectif n’est pas atteint ?", "Exercices ciblés et nouvelle vérification"),
], widths=[3, 6, 7])
doc.add_heading("3.1 Le diagnostic n’est pas une sanction", level=2)
p("Utiliser quelques questions courtes, couvrant les prérequis essentiels. Analyser les erreurs par nature : notion oubliée, calcul, interprétation, raisonnement, notation ou rédaction. Prévoir ensuite des groupes de besoin et une remédiation courte plutôt qu’une longue reprise magistrale.")

# 4
doc.add_heading("4. Choisir et adapter un sujet sans piéger les élèves", level=1)
doc.add_heading("4.1 Les huit contrôles avant de retenir un document", level=2)
numbered([
    "Cursus, niveau et filière identiques à ceux de la classe.",
    "Chapitres compatibles avec la progression réellement terminée.",
    "Langue, notations et conventions comprises par les élèves.",
    "Durée et charge de lecture réalistes pour le créneau disponible.",
    "Difficulté progressive et objectifs représentés.",
    "Figures, tableaux, données et unités lisibles et exacts.",
    "Barème cohérent avec le temps et les compétences visées.",
    "Source et année conservées ; droits d’utilisation respectés.",
])
doc.add_heading("4.2 Adapter sans dénaturer", level=2)
bullets([
    "Extraire un exercice plutôt que d’imposer un sujet annuel complet pour un contrôle de chapitre.",
    "Modifier les données numériques seulement après avoir refait tous les calculs.",
    "Ajouter une question intermédiaire si l’objectif est d’évaluer une méthode et non une intuition experte.",
    "Supprimer les notions non enseignées ; ne pas compter sur le fait que les élèves les devineront.",
    "Conserver le sujet original séparément et enregistrer la version adaptée avec un numéro de version.",
    "Ne pas transformer une ancienne épreuve en prétendue épreuve officielle récente.",
])
note("Test indispensable", "Résoudre le sujet dans les conditions des élèves, sans consulter la solution. Estimer ensuite le temps de lecture, de rédaction et de vérification. Le temps de l’enseignant expert n’est pas le temps de l’élève.", PALE_GREEN)

# 5
doc.add_heading("5. Concevoir une évaluation équilibrée", level=1)
p("Commencer par un tableau de spécification : chaque question doit avoir une fonction. Une épreuve n’est pas seulement une suite d’exercices trouvés en ligne.")
table(["Dimension", "Exemples"], [
    ("Contenu", "Chapitres et sous-notions réellement enseignés"),
    ("Compétence", "Reconnaître, appliquer, représenter, modéliser, justifier, démontrer, contrôler un résultat"),
    ("Difficulté", "Accès, application guidée, application autonome, synthèse"),
    ("Forme", "Calcul, construction, lecture graphique, question ouverte, problème"),
    ("Charge", "Nombre de questions, longueur du texte, calculs, figures et temps de rédaction"),
], widths=[4, 12])
doc.add_heading("5.1 Exemple non prescriptif pour une épreuve de 20 points", level=2)
p("Cet exemple sert uniquement à apprendre à équilibrer une épreuve. Adapter les points et la durée au niveau, aux consignes locales et aux objectifs.")
table(["Partie", "Fonction", "Points", "Temps indicatif"], [
    ("A", "Prérequis et notions essentielles", "5", "15 min"),
    ("B", "Application directe d’une méthode", "6", "25 min"),
    ("C", "Application autonome et justification", "6", "30 min"),
    ("D", "Question de synthèse ou contrôle du raisonnement", "3", "20 min"),
    ("Total", "Lecture et relecture incluses dans l’estimation", "20", "90 min"),
], widths=[2, 9, 2, 3])
doc.add_heading("5.2 Éviter les biais fréquents", level=2)
bullets([
    "Une épreuve composée uniquement d’exercices difficiles ne mesure pas correctement les acquis essentiels.",
    "Une épreuve trop longue évalue surtout la vitesse.",
    "Une question ambiguë mesure la capacité à deviner l’intention de l’enseignant.",
    "Un exercice très guidé ne permet pas toujours de savoir si l’élève sait travailler seul.",
    "Une seule question de synthèse ne doit pas faire perdre la totalité des points essentiels.",
])

# 6
doc.add_heading("6. Préparer le corrigé et le barème", level=1)
p("Rédiger le corrigé avant de distribuer le sujet. Il doit montrer les réponses attendues, les méthodes possibles, les points associés et les erreurs qui interrompent ou non le raisonnement.")
doc.add_heading("6.1 Principes de barème", level=2)
bullets([
    "Attribuer les points aux étapes observables : interprétation, choix de méthode, justification, calcul, résultat et contrôle.",
    "Éviter la double pénalisation d’une même erreur lorsque la suite est cohérente avec le résultat erroné.",
    "Prévoir les méthodes alternatives valides et les accorder lors de la correction.",
    "Distinguer l’erreur de calcul de l’absence de raisonnement mathématique.",
    "Faire une correction pilote de quelques copies, puis harmoniser le barème avant de poursuivre.",
])
doc.add_heading("6.2 Utiliser un corrigé trouvé en ligne", level=2)
p("Le refaire entièrement. Vérifier les étapes, les valeurs, les figures et la cohérence du barème. Conserver la mention « proposition de corrigé » lorsque le document n’est pas officiel. Ne pas diffuser une correction erronée sous prétexte qu’elle provient d’un site connu.")

# 7
doc.add_heading("7. Exploiter les résultats et organiser la remédiation", level=1)
p("La note seule ne suffit pas. Relever pour chaque question le pourcentage de réussite et les erreurs représentatives, puis décider d’une action limitée et mesurable.")
table(["Constat", "Interprétation possible", "Action"], [
    ("Nombreuses réponses blanches", "Temps insuffisant, consigne mal comprise ou prérequis absents", "Examiner les copies et les copies intermédiaires avant de conclure ; reprendre la consigne et revoir la durée."),
    ("Bonne méthode, calculs faux", "Automatismes fragiles ou manque de contrôle", "Courts entraînements ciblés et vérification systématique du résultat."),
    ("Calculs justes, justification absente", "Consignes de rédaction non acquises", "Comparer deux rédactions et faire réécrire une réponse complète."),
    ("Échec sur une notion précise", "Objectif non consolidé", "Remédiation par niveau de besoin puis courte revalidation."),
], widths=[4, 5, 7])
doc.add_heading("7.1 Boucle simple après chaque épreuve", level=2)
numbered([
    "Analyser les questions, pas seulement la moyenne de classe.",
    "Choisir au maximum deux ou trois priorités de remédiation.",
    "Faire retravailler les élèves sur une tâche voisine, pas seulement recopier le corrigé.",
    "Vérifier l’amélioration avec une courte revalidation.",
    "Conserver dans le suivi ce qui doit être modifié dans le sujet ou dans l’enseignement.",
])

# 8
doc.add_heading("8. Utiliser la banque et maintenir le classement", level=1)
doc.add_heading("8.1 Recherche recommandée", level=2)
numbered([
    "Filtrer par cursus, niveau et filière.",
    "Choisir le type d’évaluation et, si nécessaire, le semestre ou l’année.",
    "Lire le champ Établissement : la plupart des documents ne permettent pas d’identifier un lycée.",
    "Ouvrir la fiche et le PDF ; vérifier le statut, les thèmes et le corrigé.",
    "Ajouter la ressource retenue au dossier du chapitre et renseigner les champs manquants.",
])
doc.add_heading("8.2 Arborescence conseillée", level=2)
p("01_CURSUS_MAROCAIN / niveau / filière / année / type d’évaluation\n02_CURSUS_FRANCAIS / Louis_Massignon / niveau / année\n03_REFERENTIELS_OFFICIELS\n04_CORRIGES\n05_VERSIONS_ADAPTEES\n99_A_TRIER")
p("Nom conseillé : CURSUS_Niveau_Filiere_Type_Annee_Semestre_Etablissement_V01.pdf", bold=True)
doc.add_heading("8.3 Routine de maintenance", level=2)
bullets([
    "Une fois par mois : vérifier les nouveaux liens et les liens morts.",
    "Une fois par trimestre : dédoublonner et compléter les thèmes, langues et établissements.",
    "À chaque rentrée : contrôler le programme en vigueur et archiver les versions obsolètes sans les supprimer.",
    "À chaque utilisation : compléter la feuille Suivi_utilisation du classeur.",
])

# 9
doc.add_heading("9. Cas particulier : lycée Louis Massignon", level=1)
p(f"Le catalogue contient {count_massignon} liens de devoirs de seconde issus de l’archive publique de Gwendal Haudebourg. Le site disciplinaire « Maths à Bouskoura » du groupe scolaire Louis Massignon référence cette archive comme celle d’un enseignant de l’établissement. La fiche AEFE permet de vérifier l’identité institutionnelle du lycée français international Louis-Massignon.")
doc.add_heading("9.1 Corpus intégré", level=2)
bullets([
    "Devoirs flash et devoirs surveillés de seconde ;",
    f"{count_massignon} ressources uniques après fusion d’un doublon de devoir flash n°10 ;",
    "documents classés dans la section 2015-2016 de l’archive ; l’un est également référencé en 2012-2013 ;",
    "liens directs vers les PDF et lien vers la page d’archive ;",
    "corrections non repérées automatiquement : vérifier chaque document et ne pas présumer leur absence définitive.",
])
note("Attribution et actualité", "Même lorsque le nom de fichier contient « Massignon », vérifier l’en-tête du PDF. Les sujets sont anciens : contrôler leur compatibilité avec le programme français actuel et avec la progression de la classe.")
doc.add_heading("9.2 Extension à première et terminale", level=2)
p("La première version privilégie les devoirs de seconde explicitement repérés. Pour enrichir Louis Massignon, demander au coordinateur de mathématiques ou aux enseignants les archives internes autorisées, en précisant les niveaux, années, options et droits de diffusion. Ne pas présenter des ressources générales du site personnel comme des épreuves de l’établissement sans preuve.")

# 10
doc.add_heading("10. Droits, confidentialité et qualité documentaire", level=1)
bullets([
    "Conserver l’URL, le nom de la source, la date de collecte et les mentions d’auteur.",
    "Privilégier le lien vers le document lorsque les conditions de redistribution ne sont pas claires.",
    "Demander une autorisation pour diffuser des épreuves internes d’un établissement privé ou des copies d’élèves.",
    "Anonymiser les copies : noms, identifiants, signatures, notes individuelles et commentaires nominatifs.",
    "Ne pas retirer un filigrane, un logo ou une mention de propriété.",
    "Ne pas revendre une compilation de documents sans vérifier les droits associés.",
    "Ne pas contourner une authentification, un paiement ou une restriction d’accès.",
])
doc.add_heading("10.1 Contrôle qualité avant de marquer une fiche « validée »", level=2)
table(["Vérification", "Validé par", "Date", "Observation"], [
    ("Sujet ouvert et lisible", "", "", ""),
    ("Niveau, filière, année et langue contrôlés", "", "", ""),
    ("Programme actuel et progression vérifiés", "", "", ""),
    ("Corrigé refait et barème contrôlé", "", "", ""),
    ("Droits de conservation/diffusion vérifiés", "", "", ""),
    ("Doublons recherchés", "", "", ""),
], widths=[7, 3, 3, 4])

# 11
doc.add_heading("11. Plan d’action sur quatre semaines", level=1)
table(["Semaine", "Action principale", "Résultat attendu"], [
    ("1", "Choisir une classe ; rassembler les références officielles ; faire le diagnostic.", "Progression provisoire et besoins des élèves identifiés."),
    ("2", "Sélectionner 3 à 5 sujets pour le prochain chapitre ; les lire et les résoudre.", "Dossier de ressources vérifiées, classées par difficulté."),
    ("3", "Construire l’évaluation avec la grille Excel ; rédiger corrigé, barème et remédiation.", "Sujet relu, réaliste et directement exploitable."),
    ("4", "Corriger un échantillon, harmoniser, analyser les questions et revalider.", "Suivi complété et ajustements pour la séquence suivante."),
], widths=[2, 8, 7])
note("Objectif raisonnable", "Au bout d’un mois, viser une banque petite mais fiable pour une classe. L’extension aux autres niveaux viendra ensuite, avec la même méthode.", PALE_GREEN)

# 12
doc.add_heading("12. Fiches pratiques et références", level=1)
doc.add_heading("12.1 Fiche de préparation à photocopier", level=2)
table(["Rubrique", "À compléter"], [
    ("Classe / filière / date", ""),
    ("Objectifs évalués", ""),
    ("Prérequis", ""),
    ("ID des sujets consultés", ""),
    ("Questions retenues et adaptations", ""),
    ("Points et durée par exercice", ""),
    ("Difficultés prévues", ""),
    ("Corrigé et barème relus par", ""),
    ("Remédiation prévue", ""),
    ("Analyse après l’épreuve", ""),
], widths=[6, 11])
doc.add_heading("12.2 Liens institutionnels et principales sources", level=2)
references = [
    ("Ministère de l’Éducation Nationale — documents officiels", "https://www.men.gov.ma/fr/documents-officiels"),
    ("TelmidTICE", "https://telmidtice.men.gov.ma/"),
    ("AEFE — fiche Louis Massignon", "https://aefe.gouv.fr/fr/etablissements/lycee-francais-international-louis-massignon"),
    ("Maths à Bouskoura — liens recommandés", "https://sites.google.com/a/mlfmonde.org/maths-a-bouskoura/les-sites-internet-a-consulter"),
    ("Gwendal Haudebourg — devoirs de seconde", "https://gwendalhaudebourg.fr/devoirs-secondes/"),
    ("PDFMath", "https://www.pdfmath.com/"),
    ("FayssalMaths", "https://www.fayssalmaths.com/"),
    ("MonBac — mathématiques SM", "https://monbac.ma/sciences-mathematiques/mathematiques"),
    ("EDC Maroc — examens", "https://edcmaroc.com/examens?matiere=1"),
    ("Prof El Hamdaoui — régionaux 1 Bac", "https://profelhamdaoui.com/examens-regionaux-mathematiques-1bac/"),
]
for label, url in references:
    paragraph = doc.add_paragraph(style="List Bullet")
    add_hyperlink(paragraph, label, url)
    paragraph.add_run(" — " + url)
p("Consulter la feuille Sources du classeur pour la liste complète, le degré d’intégration et les précautions propres à chaque plateforme.", italic=True)
doc.add_heading("12.3 Les fichiers du kit", level=2)
bullets([
    "Catalogue_maths_Maroc.html : recherche autonome, filtres et export CSV des résultats.",
    "Index_epreuves_maths_Maroc.xlsx : base complète, sources, statistiques, grille de conception et suivi.",
    "donnees/epreuves.csv : données ouvertes pour import dans d’autres outils.",
    "scripts/ : collecte et génération reproductibles des livrables.",
])

# Propriétés et sauvegarde
doc.core_properties.title = "Guide pratique du professeur débutant — Mathématiques Lycée Maroc"
doc.core_properties.subject = "Exploitation d’une banque centralisée d’épreuves"
doc.core_properties.author = "Kit pédagogique — édition du 8 novembre 2026"
doc.core_properties.keywords = "mathématiques, Maroc, lycée, épreuves, Louis Massignon, enseignant"
docx_path = ROOT / "Guide_professeur_debutant.docx"
doc.save(docx_path)

# ---------------------------------------------------------------------------
# CATALOGUE HTML AUTONOME
# ---------------------------------------------------------------------------
source_cards = []
for s in sources:
    source_cards.append(
        '<article class="source-card"><h3>' + html.escape(s["source"]) + '</h3>'
        '<p>' + html.escape(s["nature"]) + '</p>'
        '<p><strong>Intégration :</strong> ' + html.escape(s["integration"]) + '</p>'
        '<p><strong>Précaution :</strong> ' + html.escape(s["fiabilite"]) + '</p>'
        '<a href="' + html.escape(s["url"], quote=True) + '" target="_blank" rel="noopener">Ouvrir la source ↗</a>'
        + ('<details><summary>Notes</summary><p>' + html.escape(s.get("notes", "")) + '</p></details>' if s.get("notes") else '')
        + '</article>'
    )

json_data = json.dumps(records, ensure_ascii=False, separators=(",", ":")).replace("</", "<\\/")
html_doc = r'''<!doctype html>
<html lang="fr">
<head>
<meta charset="utf-8">
<meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="Catalogue initial d'épreuves de mathématiques du lycée au Maroc, incluant des archives Louis Massignon.">
<title>Banque de mathématiques — Lycée Maroc</title>
<style>
:root{--navy:#16324f;--blue:#1f6f8b;--teal:#1b998b;--gold:#e9b949;--ink:#1e2933;--muted:#5d6873;--line:#d9e3e8;--bg:#f4f8fa;--card:#fff;--shadow:0 8px 25px rgba(22,50,79,.07)}
*{box-sizing:border-box}body{margin:0;background:var(--bg);color:var(--ink);font:15px/1.5 system-ui,-apple-system,BlinkMacSystemFont,"Segoe UI",sans-serif}a{color:var(--blue)}button,input,select{font:inherit}.wrap{max-width:1500px;margin:auto;padding:0 22px}.hero{background:linear-gradient(130deg,var(--navy),#205e78);color:white;padding:42px 0 32px}.eyebrow{text-transform:uppercase;letter-spacing:.13em;font-size:.75rem;color:#b9dfe7;font-weight:750}.hero h1{font-size:clamp(1.8rem,4vw,3.1rem);line-height:1.1;margin:.35rem 0 1rem;max-width:950px}.hero p{max-width:900px;color:#e2f0f3;font-size:1.03rem}.hero-actions{display:flex;gap:10px;flex-wrap:wrap;margin-top:20px}.btn{border:0;border-radius:9px;padding:10px 14px;background:var(--blue);color:#fff;cursor:pointer;text-decoration:none;font-weight:650;display:inline-flex;align-items:center;gap:6px}.btn:hover{filter:brightness(1.08)}.btn.secondary{background:#e6f0f3;color:var(--navy)}.btn.gold{background:var(--gold);color:var(--navy)}.btn.small{padding:6px 10px;font-size:.84rem}.stats{display:grid;grid-template-columns:repeat(4,minmax(0,1fr));gap:12px;margin-top:24px}.stat{background:rgba(255,255,255,.11);border:1px solid rgba(255,255,255,.16);padding:14px;border-radius:12px}.stat strong{display:block;font-size:1.65rem}.stat span{font-size:.82rem;color:#e2f0f3}.notice{background:#fff5d9;border-left:5px solid var(--gold);padding:14px 18px;margin:22px 0;border-radius:7px}.tabs{display:flex;gap:5px;border-bottom:1px solid var(--line);margin:20px 0}.tab{border:0;background:transparent;padding:12px 16px;cursor:pointer;color:var(--muted);border-bottom:3px solid transparent;font-weight:700}.tab.active{color:var(--navy);border-bottom-color:var(--teal)}.panel{display:none}.panel.active{display:block}.filters{background:var(--card);border:1px solid var(--line);border-radius:14px;padding:16px;box-shadow:var(--shadow);display:grid;grid-template-columns:2fr repeat(3,1fr);gap:12px;position:relative}.field{display:flex;flex-direction:column;gap:5px}.field label{font-size:.76rem;font-weight:750;color:var(--muted);text-transform:uppercase;letter-spacing:.03em}.field input,.field select{width:100%;padding:10px;border:1px solid #bdccd4;border-radius:8px;background:white;color:var(--ink)}.field input:focus,.field select:focus{outline:3px solid rgba(27,153,139,.18);border-color:var(--teal)}.toolbar{grid-column:1/-1;display:flex;align-items:center;gap:10px;flex-wrap:wrap;border-top:1px solid var(--line);padding-top:12px}.result-count{font-weight:750;margin-right:auto}.cards{display:grid;gap:12px;margin:18px 0}.exam{background:var(--card);border:1px solid var(--line);border-radius:13px;padding:17px;box-shadow:0 3px 12px rgba(22,50,79,.035)}.exam-head{display:flex;gap:14px;align-items:flex-start}.exam h2{font-size:1.02rem;line-height:1.35;margin:0;flex:1}.id{font:700 .73rem ui-monospace,SFMono-Regular,Consolas,monospace;color:var(--muted);white-space:nowrap}.badges{display:flex;gap:6px;flex-wrap:wrap;margin:10px 0}.badge{display:inline-block;padding:3px 8px;background:#e8f1f4;color:var(--navy);border-radius:99px;font-size:.75rem;font-weight:650}.badge.official{background:#e2f4eb;color:#146548}.badge.training{background:#fff1c9;color:#755414}.badge.massignon{background:#eee8f8;color:#5b3b82}.meta{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:5px 18px;color:var(--muted);font-size:.86rem}.meta b{color:var(--ink)}.quality{font-size:.82rem;color:var(--muted);margin:10px 0 0}.links{display:flex;gap:8px;flex-wrap:wrap;margin-top:12px}.empty{padding:40px;text-align:center;background:white;border:1px dashed var(--line);border-radius:12px;color:var(--muted)}.pagination{display:flex;justify-content:center;align-items:center;gap:12px;margin:20px}.page-info{font-weight:650}.guide-grid{display:grid;grid-template-columns:repeat(2,minmax(0,1fr));gap:16px}.card{background:white;border:1px solid var(--line);border-radius:13px;padding:20px}.card h2,.card h3{color:var(--navy);margin-top:0}.card li{margin:.45rem 0}.steps{counter-reset:step;list-style:none;padding:0}.steps li{position:relative;padding-left:42px;margin:16px 0}.steps li:before{counter-increment:step;content:counter(step);position:absolute;left:0;top:0;background:var(--teal);color:#fff;width:28px;height:28px;display:grid;place-items:center;border-radius:50%;font-weight:750}.sources-grid{display:grid;grid-template-columns:repeat(3,minmax(0,1fr));gap:14px}.source-card{background:white;border:1px solid var(--line);border-radius:12px;padding:17px}.source-card h3{font-size:1rem;color:var(--navy)}.source-card p{font-size:.86rem}.source-card details{font-size:.82rem;margin-top:10px}.footer{padding:30px 0 45px;color:var(--muted);font-size:.85rem}.kbd{font:700 .78rem ui-monospace,monospace;background:#e7eef1;border-radius:5px;padding:3px 6px}.rtl{direction:rtl;text-align:right}.print-only{display:none}
@media(max-width:950px){.stats{grid-template-columns:repeat(2,1fr)}.filters{grid-template-columns:repeat(2,1fr)}.sources-grid{grid-template-columns:repeat(2,1fr)}.guide-grid{grid-template-columns:1fr}}
@media(max-width:600px){.wrap{padding:0 13px}.hero{padding-top:28px}.filters,.sources-grid{grid-template-columns:1fr}.stats{grid-template-columns:repeat(2,1fr)}.meta{grid-template-columns:1fr}.exam-head{flex-direction:column;gap:4px}.toolbar .btn{flex:1;justify-content:center}.tabs{overflow:auto}.tab{white-space:nowrap}}
@media print{body{background:white}.hero{background:white;color:black;padding:10px 0}.hero p,.stat span{color:#333}.hero-actions,.tabs,.filters,.pagination,.links,.footer{display:none!important}.stats{display:none}.panel{display:block!important}.exam,.card,.source-card{box-shadow:none;break-inside:avoid}.notice{border:1px solid #999}.print-only{display:block}}
</style>
</head>
<body>
<header class="hero"><div class="wrap">
<div class="eyebrow">Ressource pédagogique • édition du __DATE__</div>
<h1>Banque d’épreuves de mathématiques<br>du lycée au Maroc</h1>
<p>Recherchez parmi <strong>__COUNT__ liens publics</strong> : contrôles, devoirs, examens blancs, olympiades et annales. Le cursus marocain est séparé des archives de <strong>Louis Massignon</strong>, en seconde du cursus français.</p>
<div class="hero-actions"><button class="btn gold" onclick="showMassignon()">Voir Louis Massignon</button><button class="btn secondary" onclick="switchTab('guide')">Méthode pour débuter</button><button class="btn secondary" onclick="window.print()">Imprimer</button></div>
<div class="stats"><div class="stat"><strong>__COUNT__</strong><span>évaluations indexées</span></div><div class="stat"><strong>__NATIONAL__</strong><span>liens nationaux</span></div><div class="stat"><strong>__REGIONAL__</strong><span>liens régionaux</span></div><div class="stat"><strong>__MASSIGNON__</strong><span>archives Louis Massignon</span></div></div>
</div></header>
<main class="wrap">
<div class="notice"><strong>Base initiale, non exhaustive.</strong> Les liens et les titres ont été collectés le __DATE__. Ouvrez chaque sujet avant utilisation : vérifiez la filière, l’année, la langue, le programme, le barème et le corrigé. Une source secondaire ne certifie pas à elle seule le caractère officiel. Des doublons entre plateformes sont possibles.</div>
<nav class="tabs" aria-label="Sections"><button class="tab active" data-tab="catalogue" onclick="switchTab('catalogue')">Catalogue</button><button class="tab" data-tab="guide" onclick="switchTab('guide')">Guide du professeur</button><button class="tab" data-tab="sources" onclick="switchTab('sources')">Sources et fiabilité</button></nav>
<section id="catalogue" class="panel active">
<div class="filters" aria-label="Filtres du catalogue">
<div class="field"><label for="q">Recherche libre</label><input id="q" type="search" placeholder="Titre, chapitre, établissement, année, ID…" oninput="resetPageAndRender()"></div>
<div class="field"><label for="cursus">Cursus</label><select id="cursus" onchange="updateDependentFilters();resetPageAndRender()"></select></div>
<div class="field"><label for="niveau">Niveau</label><select id="niveau" onchange="updateDependentFilters();resetPageAndRender()"></select></div>
<div class="field"><label for="filiere">Filière</label><select id="filiere" onchange="resetPageAndRender()"></select></div>
<div class="field"><label for="type">Type d’épreuve</label><select id="type" onchange="resetPageAndRender()"></select></div>
<div class="field"><label for="source">Source</label><select id="source" onchange="resetPageAndRender()"></select></div>
<div class="field"><label for="corrige">Corrigé</label><select id="corrige" onchange="resetPageAndRender()"><option value="">Tous les états</option><option value="yes">Corrigé repéré</option><option value="check">À vérifier / non repéré</option></select></div>
<div class="field"><label for="etablissement">Établissement</label><select id="etablissement" onchange="resetPageAndRender()"></select></div>
<div class="toolbar"><span class="result-count" id="resultCount"></span><button class="btn secondary small" onclick="clearFilters()">Réinitialiser</button><button class="btn small" onclick="exportFiltered()">Exporter la sélection CSV</button></div>
</div>
<div id="cards" class="cards" aria-live="polite"></div>
<div class="pagination"><button class="btn secondary small" id="prev" onclick="changePage(-1)">← Précédent</button><span class="page-info" id="pageInfo"></span><button class="btn secondary small" id="next" onclick="changePage(1)">Suivant →</button></div>
</section>
<section id="guide" class="panel"><div class="guide-grid">
<article class="card"><h2>La règle des 7 étapes</h2><ol class="steps"><li><strong>Choisir le cursus et la classe.</strong> Ne jamais assimiler le tronc commun marocain à la seconde française.</li><li><strong>Consulter les références officielles.</strong> Programme, orientations, calendrier et règles de l’établissement.</li><li><strong>Faire un diagnostic.</strong> Identifier les prérequis avant de choisir la difficulté.</li><li><strong>Sélectionner peu de sujets.</strong> Commencer par 3 à 5 épreuves adaptées au chapitre.</li><li><strong>Lire, résoudre et chronométrer.</strong> Supprimer les notions non enseignées et refaire tous les calculs.</li><li><strong>Rédiger corrigé et barème.</strong> Prévoir les méthodes alternatives et faire relire.</li><li><strong>Analyser et remédier.</strong> Suivre les réussites par question, puis revalider les notions fragiles.</li></ol></article>
<article class="card"><h2>Checklist avant impression</h2><ul><li>Le sujet correspond au programme et à la progression réelle.</li><li>Les figures, notations, données et unités sont lisibles et exactes.</li><li>Les points totalisent la note prévue et le temps est réaliste.</li><li>Les élèves peuvent montrer leurs acquis essentiels avant les questions de synthèse.</li><li>Le corrigé a été refait, pas simplement téléchargé.</li><li>La source, l’année et le numéro de version sont conservés.</li><li>La remédiation est déjà prévue.</li></ul><p><strong>Classeur associé :</strong> <span class="kbd">Index_epreuves_maths_Maroc.xlsx</span></p><p>Utilisez ses feuilles <em>Grille_conception</em> et <em>Suivi_utilisation</em> pour préparer l’épreuve et noter les erreurs observées.</p></article>
<article class="card"><h2>Construire une épreuve</h2><p>Pour chaque question, indiquez : chapitre, objectif, compétence, difficulté, points et temps estimé. Une épreuve équilibrée ne se limite pas à des exercices difficiles.</p><ul><li>Partie d’accès : notions et méthodes essentielles.</li><li>Partie d’application : travail autonome attendu.</li><li>Partie de justification : raisonnement et rédaction.</li><li>Partie de synthèse : dose adaptée au niveau et à la durée.</li></ul><p>Évitez la double pénalisation d’une même erreur et harmonisez le barème après une correction pilote.</p></article>
<article class="card"><h2>Organisation Drive conseillée</h2><p><span class="kbd">01_CURSUS_MAROCAIN</span><br>Niveau → filière → année → type</p><p><span class="kbd">02_CURSUS_FRANCAIS</span><br>Louis_Massignon → Seconde → année</p><p><span class="kbd">03_REFERENTIELS_OFFICIELS</span><br><span class="kbd">04_CORRIGES</span><br><span class="kbd">05_VERSIONS_ADAPTEES</span><br><span class="kbd">99_A_TRIER</span></p><p><strong>Nom de fichier :</strong><br><span class="kbd">CURSUS_Niveau_Filiere_Type_Annee_V01.pdf</span></p></article>
<article class="card"><h2>Louis Massignon : précautions</h2><p>Les __MASSIGNON__ documents indexés proviennent de l’archive publique de Gwendal Haudebourg, référencée par le site disciplinaire Maths à Bouskoura. Ils relèvent de la <strong>seconde du cursus français</strong>.</p><ul><li>Vérifiez l’en-tête de chaque PDF avant l’attribution définitive.</li><li>Contrôlez la compatibilité avec le programme actuel : les sujets sont anciens.</li><li>Ne transformez pas une archive d’enseignant en épreuve officielle de l’établissement.</li><li>Pour première et terminale, demander les archives internes autorisées au coordinateur.</li></ul></article>
<article class="card"><h2>Droits et confidentialité</h2><ul><li>Conservez les sources et les mentions d’auteur.</li><li>Si les droits de redistribution sont incertains, partagez le lien plutôt que le fichier.</li><li>Demandez une autorisation pour les documents internes privés.</li><li>Anonymisez toute copie d’élève.</li><li>Ne contournez ni authentification, ni paiement, ni restriction d’accès.</li></ul><p>Le guide complet <span class="kbd">Guide_professeur_debutant.docx</span> contient les fiches pratiques, le plan d’action sur quatre semaines et les références.</p></article>
</div></section>
<section id="sources" class="panel"><div class="notice"><strong>Hiérarchie des références :</strong> textes et plateformes officielles pour le programme et l’organisation ; sujets officiels pour les annales ; archives et plateformes d’enseignants pour l’entraînement. Le nom d’un établissement n’est renseigné que lorsqu’une mention le permet.</div><div class="sources-grid">__SOURCE_CARDS__</div></section>
</main>
<footer class="footer"><div class="wrap"><strong>Kit de centralisation — version 1.0.</strong> Fichiers associés : index Excel, guide DOCX, données CSV et scripts de mise à jour. Cette page fonctionne hors ligne ; les liens vers les épreuves nécessitent une connexion.</div></footer>
<script id="catalogueData" type="application/json">__JSON_DATA__</script>
<script>
const data=JSON.parse(document.getElementById('catalogueData').textContent);
const perPage=40;let currentPage=1;let filtered=[...data];
const ids=['q','cursus','niveau','filiere','type','source','corrige','etablissement'];
const unique=(values)=>[...new Set(values.filter(Boolean))].sort((a,b)=>a.localeCompare(b,'fr'));
function fillSelect(id,values,label){const el=document.getElementById(id);const old=el.value;el.innerHTML='<option value="">'+label+'</option>'+values.map(v=>'<option value="'+escapeHtml(v)+'">'+escapeHtml(v)+'</option>').join('');if(values.includes(old))el.value=old}
function init(){fillSelect('cursus',unique(data.map(r=>r.cursus)),'Tous les cursus');fillSelect('niveau',unique(data.map(r=>r.niveau)),'Tous les niveaux');fillSelect('filiere',unique(data.map(r=>r.filiere)),'Toutes les filières');fillSelect('type',unique(data.map(r=>r.type_epreuve)),'Tous les types');fillSelect('source',unique(data.map(r=>r.source)),'Toutes les sources');fillSelect('etablissement',unique(data.map(r=>r.etablissement)),'Tous les établissements');render()}
function updateDependentFilters(){const c=document.getElementById('cursus').value,n=document.getElementById('niveau').value;const subset=data.filter(r=>(!c||r.cursus===c)&&(!n||r.niveau===n));fillSelect('filiere',unique(subset.map(r=>r.filiere)),'Toutes les filières')}
function normalized(s){return (s||'').toString().normalize('NFD').replace(/[\u0300-\u036f]/g,'').toLowerCase()}
function correctionGroup(r){const c=normalized(r.corrige);return /disponible|annonce|indique|inclus/.test(c)&&!/non|a verifier/.test(c)?'yes':'check'}
function matches(r){const q=normalized(document.getElementById('q').value.trim());const hay=normalized(Object.values(r).join(' '));return(!q||hay.includes(q))&&['cursus','niveau','filiere','type_epreuve','source','etablissement'].every(k=>{const id=k==='type_epreuve'?'type':k;return!document.getElementById(id).value||r[k]===document.getElementById(id).value})&&(!document.getElementById('corrige').value||correctionGroup(r)===document.getElementById('corrige').value)}
function escapeHtml(s){return(s??'').toString().replace(/[&<>'"]/g,c=>({'&':'&amp;','<':'&lt;','>':'&gt;',"'":'&#39;','"':'&quot;'}[c]))}
function safeUrl(u){return/^https?:\/\//i.test(u||'')?escapeHtml(u):''}
function link(url,text,cls='btn secondary small'){const u=safeUrl(url);return u?'<a class="'+cls+'" href="'+u+'" target="_blank" rel="noopener">'+escapeHtml(text)+' ↗</a>':''}
function badge(text,cls=''){return text?'<span class="badge '+cls+'">'+escapeHtml(text)+'</span>':''}
function card(r){const official=r.type_epreuve.includes('national')||r.type_epreuve.includes('régional');const mass=r.source.includes('Massignon');const titleDir=/[\u0600-\u06FF]/.test(r.titre)?' dir="auto"':'';return '<article class="exam"><div class="exam-head"><h2'+titleDir+'>'+escapeHtml(r.titre)+'</h2><span class="id">'+escapeHtml(r.id)+'</span></div><div class="badges">'+badge(r.niveau)+badge(r.filiere)+badge(r.type_epreuve,official?'official':'training')+badge(r.annee)+badge(r.session)+badge(r.region)+badge(r.etablissement,mass?'massignon':'')+'</div><div class="meta"><span><b>Cursus :</b> '+escapeHtml(r.cursus)+'</span><span><b>Source :</b> '+escapeHtml(r.source)+'</span><span><b>Thèmes :</b> '+escapeHtml(r.themes)+'</span><span><b>Corrigé :</b> '+escapeHtml(r.corrige)+'</span><span><b>Semestre :</b> '+escapeHtml(r.semestre||'Non indiqué')+'</span><span><b>Langue :</b> '+escapeHtml(r.langue)+'</span></div><p class="quality"><strong>Statut :</strong> '+escapeHtml(r.statut)+'<br><strong>Contrôle :</strong> '+escapeHtml(r.qualite)+'</p><div class="links">'+link(r.url,'Ouvrir la fiche','btn small')+link(r.lien_sujet,'Sujet / PDF')+link(r.lien_corrige,'Corrigé')+link(r.source_page,'Page source')+'</div></article>'}
function render(){filtered=data.filter(matches);const pages=Math.max(1,Math.ceil(filtered.length/perPage));if(currentPage>pages)currentPage=pages;const start=(currentPage-1)*perPage;const shown=filtered.slice(start,start+perPage);document.getElementById('resultCount').textContent=filtered.length+' résultat'+(filtered.length>1?'s':'')+' sur '+data.length;document.getElementById('cards').innerHTML=shown.length?shown.map(card).join(''):'<div class="empty">Aucun résultat. Essayez d’élargir les filtres.</div>';document.getElementById('pageInfo').textContent='Page '+currentPage+' / '+pages;document.getElementById('prev').disabled=currentPage===1;document.getElementById('next').disabled=currentPage===pages}
function resetPageAndRender(){currentPage=1;render()}function changePage(delta){currentPage+=delta;render();window.scrollTo({top:document.querySelector('.filters').offsetTop-20,behavior:'smooth'})}
function clearFilters(){ids.forEach(id=>document.getElementById(id).value='');updateDependentFilters();resetPageAndRender()}
function showMassignon(){clearFilters();switchTab('catalogue');document.getElementById('source').value='Gwendal Haudebourg / Louis Massignon';resetPageAndRender();document.querySelector('.filters').scrollIntoView({behavior:'smooth'})}
function switchTab(id){document.querySelectorAll('.panel').forEach(p=>p.classList.toggle('active',p.id===id));document.querySelectorAll('.tab').forEach(t=>t.classList.toggle('active',t.dataset.tab===id));window.scrollTo({top:document.querySelector('.tabs').offsetTop-10,behavior:'smooth'})}
function csvCell(v){return'"'+(v??'').toString().replace(/"/g,'""')+'"'}
function exportFiltered(){if(!filtered.length)return;const fields=['id','titre','cursus','niveau','filiere','type_epreuve','annee','semestre','session','region','etablissement','secteur','themes','corrige','langue','statut','source','url','lien_sujet','lien_corrige','source_page','qualite'];const csv='\ufeff'+fields.join(';')+'\n'+filtered.map(r=>fields.map(f=>csvCell(r[f])).join(';')).join('\n');const blob=new Blob([csv],{type:'text/csv;charset=utf-8'});const a=document.createElement('a');a.href=URL.createObjectURL(blob);a.download='selection_epreuves_maths.csv';a.click();URL.revokeObjectURL(a.href)}
init();
</script>
</body></html>'''
html_doc = (html_doc.replace("__DATE__", DATE).replace("__COUNT__", str(count)).replace("__NATIONAL__", str(count_national)).replace("__REGIONAL__", str(count_regional)).replace("__MASSIGNON__", str(count_massignon)).replace("__SOURCE_CARDS__", "".join(source_cards)).replace("__JSON_DATA__", json_data))
(ROOT / "Catalogue_maths_Maroc.html").write_text(html_doc, encoding="utf-8")

# ---------------------------------------------------------------------------
# README ET SOURCES MARKDOWN
# ---------------------------------------------------------------------------
readme = f"""# Banque d’épreuves de mathématiques — Lycée Maroc

**Édition du {DATE} — base initiale non exhaustive.**

Ce kit centralise **{count} liens publics d’évaluations** pour aider un professeur débutant à préparer, vérifier, adapter et exploiter des épreuves. Il distingue le cursus marocain du cursus français de Louis Massignon.

## Fichiers à ouvrir

1. **`Catalogue_maths_Maroc.html`** — catalogue autonome avec recherche, filtres, liens et export CSV. Ouvrir dans un navigateur.
2. **`Index_epreuves_maths_Maroc.xlsx`** — base complète, statistiques, sources, grille de conception d’une épreuve et suivi d’utilisation.
3. **`Guide_professeur_debutant.docx`** — méthode de travail, checklists, plan d’action sur quatre semaines et fiches pratiques.
4. **`donnees/epreuves.csv`** — {count} lignes, encodage UTF-8 avec BOM, séparateur virgule.
5. **`donnees/sources.csv`** — sources, niveau d’intégration et précautions.

## Contenu quantifié

- {count_national} liens classés « Examen national » ;
- {count_regional} liens classés « Examen régional » ;
- {count_massignon} documents rattachés aux archives Louis Massignon ;
- {count_sources} sources effectivement intégrées au catalogue, plus des références complémentaires.

Ces chiffres mesurent **les liens indexés**, pas le nombre de sujets uniques : des doublons entre plateformes sont possibles. Ils ne mesurent pas non plus la couverture de tous les lycées du Maroc.

## Précautions obligatoires

- Vérifier chaque document avant utilisation : cursus, niveau, filière, année, langue, programme, chapitre, durée, barème et correction.
- Une épreuve présentée comme officielle par une plateforme reste indexée comme **« officielle signalée — source secondaire »**.
- Un corrigé d’enseignant ou de plateforme est traité comme une **proposition**, sauf preuve de son statut officiel.
- Ne pas inventer un établissement ou une année manquante ; conserver « Non indiqué » jusqu’à vérification.
- Respecter les droits d’utilisation et anonymiser les copies d’élèves. En cas de doute, partager le lien plutôt que redistribuer le PDF.

## Organisation Drive recommandée

```text
01_CURSUS_MAROCAIN/
  TC/  1BAC/  2BAC/
    filière / année / type_évaluation
02_CURSUS_FRANCAIS/
  Louis_Massignon/Seconde/année
03_REFERENTIELS_OFFICIELS/
04_CORRIGES/
05_VERSIONS_ADAPTEES/
99_A_TRIER/
Index_epreuves_maths_Maroc.xlsx
```

Nom de fichier conseillé : `CURSUS_Niveau_Filiere_Type_Annee_Semestre_Etablissement_V01.pdf`.

## Mise à jour

Le script `scripts/collecter_sources.py` consulte les pages publiques et reconstruit les données. Les titres, rubriques et noms de fichiers servent à inférer certaines métadonnées : une relecture humaine est indispensable. Le script `scripts/generer_livrables.py` reconstruit le classeur, le guide et le catalogue.

```bash
python scripts/collecter_sources.py
python scripts/generer_livrables.py
```

Dépendances Python : `requests`, `beautifulsoup4`, `openpyxl`, `python-docx`.

## Prochaine phase recommandée

1. Choisir une classe prioritaire et valider 20 à 30 sujets réellement utilisables.
2. Dédoublonner par contenu et compléter les chapitres, langues, durées et établissements après lecture.
3. Contacter les lycées partenaires pour obtenir des archives internes autorisées, notamment Louis Massignon pour première et terminale.
4. Ajouter les cadres de référence officiels à jour et les relier à chaque filière.
5. Enrichir progressivement les filières techniques et les établissements actuellement absents.
"""
(ROOT / "LISEZ_MOI.md").write_text(readme, encoding="utf-8")

sources_md = ["# Sources et précautions", "", f"Vérification et collecte : {DATE}.", ""]
for s in sources:
    sources_md.extend([f"## {s['source']}", "", f"- **Lien :** {s['url']}", f"- **Nature :** {s['nature']}", f"- **Intégration :** {s['integration']}", f"- **Précaution :** {s['fiabilite']}"])
    if s.get("notes"):
        sources_md.append(f"- **Notes :** {s['notes']}")
    sources_md.append("")
(ROOT / "SOURCES.md").write_text("\n".join(sources_md), encoding="utf-8")

print(f"Créé : {xlsx_path.name}")
print(f"Créé : {docx_path.name}")
print("Créé : Catalogue_maths_Maroc.html")
print("Créé : LISEZ_MOI.md et SOURCES.md")
