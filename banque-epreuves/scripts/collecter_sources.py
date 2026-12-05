#!/usr/bin/env python3
"""Collecte raisonnée de liens publics d'évaluations de maths (lycée Maroc).

Le script indexe des pages et des liens ; il ne republie pas les PDF.
Les métadonnées inférées des titres doivent être vérifiées avant usage pédagogique.
Date de collecte de cette version : 2026-11-08.
"""
from __future__ import annotations

import csv
import json
import re
import time
import unicodedata
from pathlib import Path
from urllib.parse import unquote, urljoin, urlsplit, urlunsplit

import requests
from bs4 import BeautifulSoup

ROOT = Path(__file__).resolve().parents[1]
DATA = ROOT / "donnees"
DATA.mkdir(parents=True, exist_ok=True)
DATE = "2026-11-08"
HEADERS = {
    "User-Agent": "Mozilla/5.0 (compatible; CataloguePedagogique/1.0; liens publics uniquement)"
}
SESSION = requests.Session()
SESSION.headers.update(HEADERS)
TIMEOUT = 35

FIELDS = [
    "id", "titre", "cursus", "niveau", "filiere", "type_epreuve", "annee",
    "semestre", "session", "region", "etablissement", "secteur", "themes",
    "corrige", "duree", "langue", "statut", "source", "url", "lien_sujet",
    "lien_corrige", "source_page", "date_collecte", "qualite", "notes",
]

records: list[dict] = []
sources: list[dict] = []
seen_urls: set[str] = set()


def clean(text: str) -> str:
    return re.sub(r"\s+", " ", text or "").strip()


def slug(text: str) -> str:
    text = unicodedata.normalize("NFKD", text).encode("ascii", "ignore").decode()
    return re.sub(r"[^a-z0-9]+", "-", text.lower()).strip("-")


def without_query(url: str) -> str:
    p = urlsplit(url)
    return urlunsplit((p.scheme, p.netloc, p.path, "", ""))


def get(url: str) -> tuple[requests.Response, BeautifulSoup]:
    response = SESSION.get(url, timeout=TIMEOUT)
    response.raise_for_status()
    return response, BeautifulSoup(response.text, "html.parser")


def add_source(nom: str, url: str, nature: str, integration: str, fiabilite: str, notes: str = ""):
    sources.append({
        "source": nom, "url": url, "nature": nature, "integration": integration,
        "fiabilite": fiabilite, "date_verification": DATE, "notes": notes,
    })


def base_record(**kwargs) -> dict:
    row = {field: "" for field in FIELDS}
    row.update({
        "cursus": "Marocain",
        "secteur": "Non déterminé",
        "langue": "À vérifier sur le document",
        "date_collecte": DATE,
        "qualite": "Métadonnées issues du titre ; ouvrir le document avant usage.",
    })
    row.update(kwargs)
    return row


def add_record(row: dict):
    main_url = row.get("url") or row.get("lien_sujet")
    if not main_url:
        return
    key = without_query(main_url)
    if key in seen_urls:
        return
    seen_urls.add(key)
    row["url"] = key
    if row.get("lien_sujet"):
        row["lien_sujet"] = without_query(row["lien_sujet"])
    records.append(row)


THEMES = [
    ("Arithmétique", ["arithmet", "pgcd", "ppcm"]),
    ("Calcul vectoriel", ["vectoriel", "vecteur"]),
    ("Projection dans le plan", ["projection"]),
    ("Ordre dans ℝ", ["ordre-dans-r", "ordre dans r"]),
    ("Polynômes", ["polynom"]),
    ("Droite dans le plan", ["droite"]),
    ("Équations, inéquations et systèmes", ["equation", "inequation", "systeme"]),
    ("Trigonométrie", ["trigonomet"]),
    ("Statistiques", ["statistique"]),
    ("Fonctions numériques", ["generalite", "fonction-numerique", "fonctions-numeriques"]),
    ("Transformations du plan", ["transformation", "rotation"]),
    ("Géométrie dans l’espace", ["geometrie", "espace"]),
    ("Logique mathématique", ["logique"]),
    ("Ensembles et applications", ["ensemble", "application"]),
    ("Barycentre", ["barycentre"]),
    ("Produit scalaire", ["produit-scalaire", "produit scalaire"]),
    ("Produit vectoriel", ["produit-vectoriel", "produit vectoriel"]),
    ("Suites numériques", ["suite"]),
    ("Limites et continuité", ["limite", "continuite"]),
    ("Dérivation et étude de fonctions", ["deriv", "etude-de-fonction", "etude-de-fonctions"]),
    ("Nombres complexes", ["complexe"]),
    ("Logarithmes", ["logarithm"]),
    ("Exponentielles", ["exponent"]),
    ("Primitives et intégrales", ["integral", "primitive"]),
    ("Probabilités et dénombrement", ["probabil", "denombrement", "combinatoire"]),
    ("Structures algébriques", ["structure-algebrique", "structures-algebriques"]),
    ("Espaces vectoriels", ["espace-vectoriel", "espaces-vectoriels"]),
]


def infer_themes(title: str, official: bool = False) -> str:
    normalized = slug(unquote(title))
    found = [label for label, words in THEMES if any(slug(w) in normalized for w in words)]
    if found:
        return " ; ".join(dict.fromkeys(found))
    return "Programme annuel — détail à vérifier" if official else "À indexer après lecture du sujet"


def infer_year(text: str) -> str:
    decoded = unquote(text)
    years = re.findall(r"(?<!\d)(20\d{2})(?!\d)", decoded)
    if not years:
        return "Non indiquée"
    unique = list(dict.fromkeys(years))
    if len(unique) >= 2:
        # Couvre 2022-2023, 2008 à 2024 et les recueils analogues.
        return f"{unique[0]}–{unique[-1]}" if unique[0] != unique[-1] else unique[0]
    return unique[0]


def infer_semester(text: str) -> str:
    s = slug(text)
    if re.search(r"semestre[- ]*2|[-_ ]s2(?:[-_ ]|$)", s):
        return "Semestre 2"
    if re.search(r"semestre[- ]*1|[-_ ]s1(?:[-_ ]|$)", s):
        return "Semestre 1"
    return ""


def infer_session(text: str) -> str:
    decoded = unquote(text)
    s = slug(decoded)
    if "rattrapage" in s or "استدراكية" in decoded:
        return "Rattrapage"
    if "session-normale" in s or "normal" in s or "العادية" in decoded:
        return "Session normale"
    return ""


def infer_type(title: str, url: str = "") -> str:
    decoded = unquote(title + " " + url)
    s = slug(decoded)
    if "olympiade" in s:
        return "Olympiade"
    if "examen-blanc" in s or "simili" in s:
        return "Examen blanc / simili"
    if "examen-national" in s or "national-sm" in s or "nationaux" in s or "الوطني" in decoded:
        return "Examen national"
    if "regional" in s or "الجهوي" in decoded:
        return "Examen régional"
    if "diagnostique" in s or "positionnement" in s:
        return "Test diagnostique"
    if "concours" in s or "ensa" in s or "ensam" in s or "medecine" in s or "um6p" in s:
        return "Concours post-bac"
    if "synthese" in s:
        return "Devoir de synthèse"
    if any(x in s for x in ["devoir-libre", "devoir-maison", "a-domicile", "a-la-maison", "domiciel"]):
        return "Devoir maison / libre"
    if "surveill" in s or "controle" in s:
        return "Devoir surveillé / contrôle"
    return "Devoir / évaluation"


def establishment_from_title(title: str) -> str:
    s = slug(title)
    if "lydex" in s:
        return "Lydex Benguerir (mention du titre)" if "benguerir" in s else "Lydex (mention du titre)"
    if "mohammed-6" in s or "mohammed-vi" in s:
        return "Lycée Mohammed VI d’excellence (mention du titre)"
    if "ibn-elhaytam" in s or "ibn-el-haytam" in s:
        return "Lycée Ibn El Haytam (mention du titre)"
    return "Non indiqué"


# ---------------------------------------------------------------------------
# 1. PDFMath : pages publiques par filière ; uniquement les évaluations.
# ---------------------------------------------------------------------------
PDFMATH_FILIERES = [
    ("Tronc commun", "Tronc commun scientifique", "https://www.pdfmath.com/filiere/Tronc%20commun%20scientifique/"),
    ("Tronc commun", "Tronc commun littéraire", "https://www.pdfmath.com/filiere/Tronc%20commun%20litteraire/"),
    ("1ère Bac", "Sciences mathématiques", "https://www.pdfmath.com/filiere/1_ere_bac_sciences_mathematiques/"),
    ("1ère Bac", "Sciences expérimentales", "https://www.pdfmath.com/filiere/1_ere_bac_sciences_experimentales/"),
    ("1ère Bac", "Sciences économiques et gestion", "https://www.pdfmath.com/filiere/1_ere_bac_sciences_sciences_economiques-et-Gestion/"),
    ("1ère Bac", "Lettres et sciences humaines", "https://www.pdfmath.com/filiere/1_ere_bac_lettres_et_sciences_humaines/"),
    ("2ème Bac", "Sciences mathématiques", "https://www.pdfmath.com/filiere/2%20eme%20annee%20bac%20sciences%20mathematiques/"),
    ("2ème Bac", "Sciences expérimentales", "https://www.pdfmath.com/filiere/2%20eme%20annee%20bac%20sciences%20experimentales/"),
    ("2ème Bac", "Sciences économiques et gestion", "https://www.pdfmath.com/filiere/2%20eme%20annee%20bac%20sciences%20sciences%20economiques/"),
    ("2ème Bac", "Lettres et sciences humaines", "https://www.pdfmath.com/filiere/2%20eme%20annee_lettres%20et%20sciences%20humaines/"),
]


def collect_pdfmath():
    add_source(
        "PDFMath", "https://www.pdfmath.com/", "Banque associative/éditoriale de documents",
        "Pages de filières indexées : devoirs, DS, examens et olympiades",
        "Source secondaire ; statut et correction à vérifier document par document",
        "Les intitulés 'officiel' ne sont jamais déduits du seul hébergement sur le site.",
    )
    for niveau, filiere, page_url in PDFMATH_FILIERES:
        try:
            response, soup = get(page_url)
        except Exception as exc:
            sources.append({"source": f"PDFMath — {filiere}", "url": page_url, "nature": "Page filière", "integration": "Échec de collecte", "fiabilite": "À revérifier", "date_verification": DATE, "notes": str(exc)})
            continue
        count = 0
        for a in soup.find_all("a", href=True):
            href = urljoin(response.url, a["href"])
            if "/contenue/dev" not in href:
                continue
            title = clean(a.get_text(" ", strip=True)).rstrip("›").strip()
            if not title:
                continue
            kind = infer_type(title, href)
            if kind == "Concours post-bac":
                continue
            h2 = a.find_previous("h2")
            h3 = a.find_previous("h3")
            section_h2 = clean(h2.get_text(" ", strip=True)) if h2 else ""
            section_h3 = clean(h3.get_text(" ", strip=True)) if h3 else ""
            semester = infer_semester(section_h2 + " " + title)
            if not semester and "Semestre" in section_h2:
                semester = section_h2
            official = kind in {"Examen national", "Examen régional"}
            correction = "Corrigé annoncé dans le titre" if "corrig" in slug(title) else "À vérifier sur la page du document"
            status = "Épreuve officielle signalée — source secondaire" if official else "Document d’enseignant / modèle — officialité non établie"
            add_record(base_record(
                titre=title, niveau=niveau, filiere=filiere, type_epreuve=kind,
                annee=infer_year(title), semestre=semester, session=infer_session(title),
                etablissement=establishment_from_title(title), themes=infer_themes(title, official),
                corrige=correction, statut=status, source="PDFMath", url=href,
                source_page=page_url,
                notes=f"Rubrique source : {section_h3 or section_h2 or 'non lue'}",
            ))
            count += 1
        sources.append({"source": f"PDFMath — {niveau} {filiere}", "url": page_url, "nature": "Page filière", "integration": f"{count} liens d’évaluation indexés", "fiabilite": "Page accessible lors de la collecte", "date_verification": DATE, "notes": "Métadonnées principalement inférées des intitulés et rubriques."})
        time.sleep(0.15)


# ---------------------------------------------------------------------------
# 2. Louis Massignon : archives d'un enseignant référencées par Maths à Bouskoura.
# ---------------------------------------------------------------------------
def collect_massignon():
    school_page = "https://sites.google.com/a/mlfmonde.org/maths-a-bouskoura/les-sites-internet-a-consulter"
    teacher_page = "https://gwendalhaudebourg.fr/devoirs-secondes/"
    add_source("Maths à Bouskoura — Louis Massignon", school_page, "Site disciplinaire d’établissement", "Référence utilisée pour authentifier le lien vers l’archive enseignante", "Source d’établissement ; ancien site Google Sites", "Le site renvoie explicitement vers les cours et anciens devoirs de Gwendal Haudebourg.")
    add_source("Gwendal Haudebourg — Devoirs secondes", teacher_page, "Archive publique d’un enseignant", "Devoirs flash et DS de seconde indexés", "Archive identifiée ; vérifier les en-têtes des PDF avant attribution définitive")
    add_source("AEFE — Lycée français international Louis-Massignon", "https://aefe.gouv.fr/fr/etablissements/lycee-francais-international-louis-massignon", "Annuaire officiel de l’enseignement français à l’étranger", "Référence institutionnelle", "Source officielle AEFE")
    items = []
    try:
        _, soup = get(teacher_page)
        for a in soup.find_all("a", href=True):
            href = urljoin(teacher_page, a["href"])
            previous_heading = a.find_previous("strong")
            section = clean(previous_heading.get_text(" ", strip=True)) if previous_heading else ""
            items.append((href, section))
    except Exception:
        # Copie de travail des liens relevés lors de la première collecte.
        # Elle permet de régénérer le catalogue si l’hébergeur bloque les robots.
        with (DATA / "cache_massignon.csv").open(encoding="utf-8-sig") as f:
            items = [(row["url"], row["section"]) for row in csv.DictReader(f)]
    for href, section in items:
        if ".pdf" not in href.lower():
            continue
        decoded = unquote(href)
        s = slug(decoded)
        # Les deux URL du devoir flash n°10 portant Massignon servent le même
        # contenu (vérification manuelle le 2026-11-08) : conserver une seule fiche.
        if s.endswith("devoir-flash-n-10-seconde-massignon-1-pdf"):
            continue
        is_2015_section = "2015/2016" in section
        # La section 2015-2016 est la section Massignon ; hors de cette section,
        # seuls les fichiers portant explicitement Massignon sont retenus.
        if not is_2015_section and "2015-2016" not in s and "massignon" not in s:
            continue
        kind = "Devoir flash" if "devoir-flash" in s else "Devoir surveillé / contrôle"
        number = ""
        if kind == "Devoir flash":
            m = re.search(r"devoir-flash-n-(\d+)", s)
            number = m.group(1) if m else ""
        else:
            m = re.search(r"devoir-surveille-(?:n-)?(\d+)", s)
            number = m.group(1) if m else ""
        title = f"{kind} n°{number} — Seconde" if number else f"{kind} — Seconde"
        year = "2015-2016" if is_2015_section or "2015-2016" in s else "2012-2013 (classement de la page)"
        explicit = "massignon" in s
        extra_note = "Ne pas mélanger avec le tronc commun marocain : il s’agit de la seconde du cursus français."
        if s.endswith("devoir-flash-n-10-seconde-massignon-pdf"):
            year = "2015-2016 ; également référencé en 2012-2013"
            extra_note += " La même ressource est aussi liée dans la section 2012-2013 avec le suffixe -1 ; contenu identique, doublon fusionné."
        verified_themes = {
            "devoir-flash-n-1-1-seconde-2015-2016-pdf": "Lecture graphique : images et antécédents ; inéquation et intervalles",
            "devoir-flash-n-10-seconde-massignon-pdf": "Vecteurs et coordonnées dans un repère",
            "devoir-surveille-1-1-seconde-2015-2016-pdf": "Fonctions et lecture graphique ; géométrie repérée ; cercle ; parallélogrammes",
            "devoir-surveille-2-1-seconde-massignon-2015-2016-pdf": "Géométrie analytique ; ensembles de définition ; système de deux équations",
        }
        themes = verified_themes.get(s.rsplit("/", 1)[-1], "À indexer après lecture du sujet")
        add_record(base_record(
            titre=title, cursus="Français — réseau AEFE/MLF", niveau="Seconde",
            filiere="Cursus français", type_epreuve=kind, annee=year,
            etablissement="Lycée français international Louis-Massignon",
            secteur="Privé — enseignement français homologué",
            themes=themes, corrige="Non repéré sur la page d’archive",
            duree="1 heure" if s.rsplit("/", 1)[-1] in {"devoir-surveille-1-1-seconde-2015-2016-pdf", "devoir-surveille-2-1-seconde-massignon-2015-2016-pdf"} else "",
            langue="Français", statut="Archive d’enseignant référencée par le site disciplinaire de l’établissement",
            source="Gwendal Haudebourg / Louis Massignon", url=href, lien_sujet=href,
            source_page=teacher_page,
            qualite=("Nom de fichier explicitement Massignon ; contrôler tout de même le PDF." if explicit else "Section Massignon 2015-2016 de l’archive ; vérifier l’en-tête du PDF."),
            notes=extra_note,
        ))


# ---------------------------------------------------------------------------
# 3. MonBac : annales nationales SM et PC, années et sessions lues dans les URL.
# ---------------------------------------------------------------------------
def collect_monbac():
    categories = [
        ("Sciences mathématiques A et B", "https://monbac.ma/sciences-mathematiques/mathematiques"),
        ("Sciences physiques (PC)", "https://monbac.ma/sciences-physiques/mathematiques"),
    ]
    for filiere, category in categories:
        add_source(f"MonBac — {filiere}", category, "Banque privée d’annales", "Sessions nationales indexées", "Source secondaire ; les sujets sont présentés comme officiels par le site")
        _, soup = get(category)
        exam_links = set()
        correction_links = set()
        subject_links = set()
        for a in soup.find_all("a", href=True):
            href = without_query(urljoin(category, a["href"]))
            if "/mathematiques/20" not in href:
                continue
            if href.endswith("/corrige"):
                correction_links.add(href)
            elif href.endswith("/sujet"):
                subject_links.add(href)
            elif re.search(r"/20\d{2}-session-(?:normale|rattrapage)/?$", href):
                exam_links.add(href.rstrip("/"))
        for href in sorted(exam_links, reverse=True):
            m = re.search(r"/(20\d{2})-session-(normale|rattrapage)", href)
            year, session_slug = m.groups()
            session = "Session normale" if session_slug == "normale" else "Rattrapage"
            correction_url = href + "/corrige"
            subject_url = href + "/sujet"
            has_correction = correction_url in correction_links
            add_record(base_record(
                titre=f"Examen national de mathématiques {year} — {filiere} — {session}",
                niveau="2ème Bac", filiere=filiere, type_epreuve="Examen national",
                annee=year, session=session, secteur="Public et privé — examen national",
                etablissement="Non applicable", themes="Programme annuel — détail à vérifier",
                corrige="Corrigé disponible (proposition publiée par le site)" if has_correction else "Corrigé non repéré sur la page",
                duree="Voir le sujet", statut="Épreuve officielle signalée — source secondaire",
                source="MonBac", url=href, lien_sujet=subject_url if subject_url in subject_links else "",
                lien_corrige=correction_url if has_correction else "", source_page=category,
                qualite="Année, session et filière lues dans l’URL ; contrôler le PDF et le cadre de référence de l’année.",
            ))


# ---------------------------------------------------------------------------
# 4. FayssalMaths : devoirs TCS et annales/expérimentales, PDF publics.
# ---------------------------------------------------------------------------
def collect_fayssal():
    tcs_page = "https://www.fayssalmaths.com/tronc-commun-sciences/devoirs-corrig%C3%A9s-tronc-commun-sciences/"
    add_source("FayssalMaths — Devoirs TCS", tcs_page, "Site public d’un enseignant", "PDF de devoirs TCS indexés", "Documents/modèles d’enseignant ; officialité non présumée")
    _, soup = get(tcs_page)
    for a in soup.find_all("a", href=True):
        href = without_query(urljoin(tcs_page, a["href"]))
        if ".pdf" not in href.lower():
            continue
        filename = unquote(urlsplit(href).path.rsplit("/", 1)[-1]).replace("+", " ")
        title = filename.rsplit(".", 1)[0]
        kind = infer_type(title, href)
        if kind == "Concours post-bac":
            continue
        number_match = re.search(r"devoir[- ]+(\d+)", slug(title))
        number = int(number_match.group(1)) if number_match else None
        semester = infer_semester(title)
        if not semester and number:
            semester = "Semestre 1" if number <= 3 else "Semestre 2"
        add_record(base_record(
            titre=title, niveau="Tronc commun", filiere="Tronc commun scientifique",
            type_epreuve=kind, annee=infer_year(title), semestre=semester,
            etablissement="Non indiqué", themes=infer_themes(title),
            corrige="Corrigé annoncé dans le nom du fichier" if "corr" in slug(title) else "Non indiqué",
            statut="Document/modèle d’enseignant — officialité non établie", source="FayssalMaths",
            url=href, lien_sujet=href, source_page=tcs_page,
            notes="Le semestre est inféré du numéro de devoir lorsqu’il n’est pas écrit dans le titre.",
        ))

    national_page = "https://www.fayssalmaths.com/2-bac-sciences-exp%C3%A9rimentales/examens-nationaux-corrig%C3%A9s-math%C3%A9matiques-2bac-sciences-exp%C3%A9rimentales/"
    add_source("FayssalMaths — Nationaux 2 Bac expérimentales", national_page, "Site public d’un enseignant", "Recueils thématiques, sessions nationales et examens blancs indexés", "Source secondaire ; sujets officiels et propositions de corrigés à distinguer")
    _, soup = get(national_page)
    for a in soup.find_all("a", href=True):
        href = without_query(urljoin(national_page, a["href"]))
        if ".pdf" not in href.lower():
            continue
        filename = unquote(urlsplit(href).path.rsplit("/", 1)[-1]).replace("+", " ")
        title = filename.rsplit(".", 1)[0]
        s = slug(title)
        if not any(k in s for k in ["examen-national", "examens-nationaux", "examen-blanc"]):
            continue
        kind = "Examen blanc / simili" if "blanc" in s else ("Recueil thématique d’annales nationales" if any(k in s for k in ["nombres-complexes", "suites", "logarithme", "exponentielle", "integrale", "geometrie", "probabilite"]) else "Examen national")
        year = infer_year(title)
        # Quelques noms de fichiers utilisent 25, 15 ou 08 pour l'année de session.
        if year == "Non indiquée":
            m = re.search(r"examen-national-(\d{2})-", s)
            if m:
                year = "20" + m.group(1)
        add_record(base_record(
            titre=title, niveau="2ème Bac", filiere="Sciences expérimentales (PC/SVT/ST selon la page source)",
            type_epreuve=kind, annee=year, session=infer_session(title),
            secteur="Public et privé — annales nationales" if kind != "Examen blanc / simili" else "Non déterminé",
            etablissement="Non applicable" if kind != "Examen blanc / simili" else "Non indiqué",
            themes=infer_themes(title, kind != "Examen blanc / simili"),
            corrige="Corrigé annoncé dans le nom du fichier" if "corr" in s else "À vérifier",
            statut="Épreuve officielle/recueil signalé — source secondaire" if kind != "Examen blanc / simili" else "Modèle d’entraînement — non officiel",
            source="FayssalMaths", url=href, lien_sujet=href, source_page=national_page,
            qualite="Nom de fichier analysé ; vérifier l’année, la filière et le caractère du corrigé sur le PDF.",
        ))


# ---------------------------------------------------------------------------
# 5. Examens régionaux 1 Bac Lettres : sujets PDF publics.
# ---------------------------------------------------------------------------
def collect_regionaux_lettres():
    page = "https://profelhamdaoui.com/examens-regionaux-mathematiques-1bac/"
    add_source("Prof El Hamdaoui — Régionaux 1 Bac", page, "Site public d’un enseignant", "Sujets régionaux Lettres indexés", "Source secondaire ; couverture partielle des régions et sessions")
    _, soup = get(page)
    region_terms = [
        (["beni-mellal", "بني-ملال"], "Béni Mellal-Khénifra"),
        (["marrakech", "مراكش"], "Marrakech-Safi"),
        (["draa", "درعة"], "Drâa-Tafilalet"),
        (["souss", "سوس"], "Souss-Massa"),
        (["guelmim", "كلميم"], "Guelmim-Oued Noun"),
        (["laayoun", "laayoune", "العيون"], "Laâyoune-Sakia El Hamra"),
        (["tanger", "طنجة"], "Tanger-Tétouan-Al Hoceïma"),
        (["الشرق", "oriental"], "Oriental"),
        (["fes", "فاس"], "Fès-Meknès"),
        (["rabat", "الرباط"], "Rabat-Salé-Kénitra"),
        (["casa", "الدار-البيضاء"], "Casablanca-Settat"),
        (["dakhla", "الداخلة"], "Dakhla-Oued Ed-Dahab"),
    ]
    for a in soup.find_all("a", href=True):
        href = without_query(urljoin(page, a["href"]))
        if ".pdf" not in href.lower():
            continue
        decoded = unquote(href)
        s = slug(decoded)
        if "regional" not in s and "الجهوي" not in decoded:
            continue
        year = infer_year(decoded)
        region = "À lire sur le sujet"
        for terms, label in region_terms:
            if any(term in s or term in decoded for term in terms):
                region = label
                break
        add_record(base_record(
            titre=f"Examen régional de mathématiques {year} — 1ère Bac Lettres — {region}",
            niveau="1ère Bac", filiere="Lettres et sciences humaines", type_epreuve="Examen régional",
            annee=year, session=infer_session(decoded) or "Session normale (à confirmer)", region=region,
            secteur="Public et privé — examen régional", etablissement="Non applicable",
            themes="Programme annuel — détail à vérifier", corrige="Non indexé ici ; rechercher le lien de correction sur la page source",
            statut="Épreuve officielle signalée — source secondaire", source="Prof El Hamdaoui",
            url=href, lien_sujet=href, source_page=page,
            qualite="Région et année inférées du nom du PDF ; vérifier l’en-tête du sujet.",
        ))


# ---------------------------------------------------------------------------
# 6. EDC Maroc : uniquement la matière mathématiques.
# ---------------------------------------------------------------------------
def collect_edc():
    base = "https://edcmaroc.com/examens?matiere=1"
    add_source("EDC Maroc", base, "Plateforme éducative", "Évaluations de mathématiques indexées", "Documents/modèles et annales ; statut à vérifier")
    page_no = 1
    while page_no <= 5:
        page = base + (f"&page={page_no}" if page_no > 1 else "")
        _, soup = get(page)
        links = {}
        for a in soup.find_all("a", href=True):
            href = without_query(urljoin(page, a["href"]))
            if re.search(r"/examens/\d+-", href):
                title = clean(a.get_text(" ", strip=True))
                if title and not title.lower().startswith("ouvrir"):
                    links[href] = title
        if not links:
            break
        for href, title in links.items():
            if "physique" in slug(title) and "mathematique" not in slug(title):
                continue
            try:
                _, detail = get(href)
                detail_text = clean(detail.get_text(" ", strip=True))
            except Exception:
                detail_text = ""
            kind = infer_type(title + " " + detail_text[:250], href)
            level_match = re.search(r"Niveau\s*(Tronc Commun|1ère Bac|2ème Bac)", detail_text, re.I)
            if level_match:
                niveau = {"tronc commun": "Tronc commun", "1ère bac": "1ère Bac", "2ème bac": "2ème Bac"}[level_match.group(1).lower()]
            elif kind in {"Examen national", "Examen régional"}:
                niveau = "2ème Bac" if kind == "Examen national" else "1ère Bac"
            else:
                niveau = "À préciser"
            filiere_match = re.search(r"Filière\s*(Tronc Commun Scientifique et Technologique|Tronc Commun Lettres|Sciences Mathématiques A et B|Sciences Mathématiques|Sciences Expérimentales|Sciences Physiques|Sciences de la Vie et de la Terre)", detail_text, re.I)
            if filiere_match:
                filiere = filiere_match.group(1)
            elif "العلوم الرياضية" in unquote(title + " " + href):
                filiere = "Sciences mathématiques A et B"
            else:
                filiere = "À préciser sur le sujet"
            year = infer_year(title + " " + href)
            if year == "Non indiquée":
                year_match = re.search(r"(?:Contrôle|Examen|Devoir surveillé)\s+(20\d{2})", detail_text)
                if year_match:
                    year = year_match.group(1)
            official = kind in {"Examen national", "Examen régional"}
            correction = "Corrigé indiqué dans le titre" if "corrig" in slug(title) else "À vérifier sur la page du document"
            add_record(base_record(
                titre=title, niveau=niveau, filiere=filiere, type_epreuve=kind,
                annee=year, semestre=infer_semester(title + " " + detail_text[:500]),
                session=infer_session(title + " " + href), etablissement="Non indiqué",
                secteur="Public et privé — examen" if official else "Non déterminé",
                themes=infer_themes(detail_text[:700] or title, official), corrige=correction,
                statut="Épreuve officielle signalée — source secondaire" if official else "Document/modèle — officialité non établie",
                source="EDC Maroc", url=href, source_page=page,
                qualite="Fiche détail consultée ; vérifier néanmoins le document avant utilisation.",
            ))
            time.sleep(0.08)
        # Arrêter si aucun lien de page suivante n'existe.
        next_page = base + f"&page={page_no + 1}"
        if page_no >= 1 and not any(a.get("href", "").endswith(f"page={page_no + 1}") for a in soup.find_all("a", href=True)):
            break
        page_no += 1
        time.sleep(0.15)


# ---------------------------------------------------------------------------
# 7. Références complémentaires pour l'enseignant et futures collectes.
# ---------------------------------------------------------------------------
def add_reference_sources():
    refs = [
        ("Ministère de l’Éducation Nationale — Documents officiels", "https://www.men.gov.ma/fr/documents-officiels", "Référentiels et documents institutionnels", "Référence à consulter avant toute utilisation", "Source officielle"),
        ("Ministère — Notes administratives", "https://www.men.gov.ma/fr/notes", "Notes sur l’organisation des examens", "Référence administrative", "Source officielle"),
        ("TelmidTICE", "https://telmidtice.men.gov.ma/", "Ressources pédagogiques institutionnelles", "Référence pédagogique ; accès variable selon les pages", "Plateforme du MEN"),
        ("FayssalMaths — Progressions pédagogiques", "https://www.fayssalmaths.com/ressources-professeur-word-pdf/progression-p%C3%A9dagogique/", "Exemples de progressions", "Référence de travail non officielle", "À comparer au programme officiel en vigueur"),
        ("Sigmaths — Documents Maroc", "https://www.sigmaths.net/docEtranger/documents.php?country=maroc", "Documents déposés par des enseignants", "Source complémentaire à explorer et dédoublonner", "Source secondaire, dépôts d’utilisateurs"),
        ("Scola.ma — Nationaux maths PC 2026", "https://scola.ma/fr/2eme-bac/physical-science/maths/fonctions-logarithmiques/examens-nationaux", "Annales et corrigés", "Source complémentaire repérée", "Source secondaire"),
        ("VMaths — Bac Maroc 2025 SM", "https://www.vmaths.fr/bac-mathematiques-maroc-2025-sujet-et-corrige/", "Sujet et proposition de corrigé", "Référence repérée ; liens 2024, 2025 et 2026", "Enseignant identifié ; corrigé présenté comme une proposition"),
        ("TroncCommun.com — Mathématiques", "https://tronccommun.com/matiere/mathematiques/", "Devoirs et corrigés", "Source complémentaire à dédoublonner", "Source secondaire ; ne pas présumer le caractère officiel des modèles"),
        ("X Riadiat — Devoirs TCS", "https://xriadiat.e-monsite.com/pages/tronc-commun-sciences/series-1et-devoirs-et-controles-et-interrogations-pour-tcs.html", "Devoirs et corrections", "Source complémentaire à dédoublonner", "Site d’enseignant"),
        ("Maths Tutor Lycée", "https://lycee.mathtutor.ma/", "Cours, exercices, contrôles et examens", "Source complémentaire repérée", "Source secondaire"),
    ]
    for name, url, nature, integration, reliability in refs:
        add_source(name, url, nature, integration, reliability)


def finalize():
    # Harmonisation des libellés provenant de plateformes différentes.
    aliases = {
        "Tronc Commun Scientifique et Technologique": "Tronc commun scientifique et technologique",
        "Sciences Mathématiques A et B": "Sciences mathématiques A et B",
        "Sciences Expérimentales": "Sciences expérimentales",
        "Sciences Mathématiques": "Sciences mathématiques",
        "Sciences Physiques": "Sciences physiques",
        "Tronc Commun Lettres": "Tronc commun littéraire",
    }
    for row in records:
        row["filiere"] = aliases.get(row["filiere"], row["filiere"])

    # Tri pédagogique puis attribution d'identifiants stables dans cette édition.
    order_cursus = {"Marocain": 0, "Français — réseau AEFE/MLF": 1}
    order_niveau = {"Tronc commun": 0, "1ère Bac": 1, "2ème Bac": 2, "Seconde": 3}
    records.sort(key=lambda r: (
        order_cursus.get(r["cursus"], 9), order_niveau.get(r["niveau"], 9),
        r["filiere"], r["type_epreuve"], r["annee"], r["titre"], r["url"],
    ))
    for i, row in enumerate(records, 1):
        row["id"] = f"MATH-MA-{i:04d}"

    with (DATA / "epreuves.csv").open("w", encoding="utf-8-sig", newline="") as f:
        writer = csv.DictWriter(f, fieldnames=FIELDS)
        writer.writeheader()
        writer.writerows(records)
    with (DATA / "sources.csv").open("w", encoding="utf-8-sig", newline="") as f:
        fields = ["source", "url", "nature", "integration", "fiabilite", "date_verification", "notes"]
        writer = csv.DictWriter(f, fieldnames=fields)
        writer.writeheader()
        writer.writerows(sources)
    (DATA / "catalogue.json").write_text(json.dumps(records, ensure_ascii=False, indent=2), encoding="utf-8")
    (DATA / "sources.json").write_text(json.dumps(sources, ensure_ascii=False, indent=2), encoding="utf-8")
    (DATA / "schema.json").write_text(json.dumps({"champs": FIELDS, "date_collecte": DATE, "avertissement": "Index initial non exhaustif. Vérifier chaque document, son année, sa filière, sa langue, son corrigé et ses droits d’utilisation."}, ensure_ascii=False, indent=2), encoding="utf-8")
    print(f"{len(records)} évaluations indexées")
    print(f"{len(sources)} lignes de sources")
    from collections import Counter
    print("Par source :", dict(Counter(r['source'] for r in records)))
    print("Par niveau :", dict(Counter(r['niveau'] for r in records)))
    print("Par type :", dict(Counter(r['type_epreuve'] for r in records)))


if __name__ == "__main__":
    collect_pdfmath()
    collect_massignon()
    collect_monbac()
    collect_fayssal()
    collect_regionaux_lettres()
    collect_edc()
    add_reference_sources()
    finalize()
