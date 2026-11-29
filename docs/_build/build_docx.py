import os

from docx import Document
from docx.enum.table import WD_TABLE_ALIGNMENT
from docx.enum.text import WD_ALIGN_PARAGRAPH
from docx.oxml import OxmlElement
from docx.oxml.ns import qn
from docx.shared import Inches, Pt, RGBColor

HERE = os.path.dirname(os.path.abspath(__file__))
OUT_PATH = os.path.abspath(os.path.join(HERE, "..", "12 - School Years, Year Levels and Elections Guide.docx"))

NAVY = RGBColor(0x18, 0x3C, 0x36)
GREEN = RGBColor(0x2F, 0x7D, 0x62)
INK = RGBColor(0x26, 0x35, 0x2F)
MUTED = RGBColor(0x66, 0x76, 0x6F)
NAVY_HEX = "183C36"
PALE_HEX = "EAF3EE"

doc = Document()

normal = doc.styles["Normal"]
normal.font.name = "Calibri"
normal.font.size = Pt(10.5)
normal.font.color.rgb = INK
normal.paragraph_format.space_after = Pt(6)
normal.paragraph_format.line_spacing = 1.12

for name, size, color, before in (("Heading 1", 15, NAVY, 14), ("Heading 2", 12.5, GREEN, 10)):
    style = doc.styles[name]
    style.font.name = "Calibri"
    style.font.size = Pt(size)
    style.font.bold = True
    style.font.color.rgb = color
    style.paragraph_format.space_before = Pt(before)
    style.paragraph_format.space_after = Pt(5)

for section in doc.sections:
    section.top_margin = Inches(0.8)
    section.bottom_margin = Inches(0.8)
    section.left_margin = Inches(0.9)
    section.right_margin = Inches(0.9)

footer = doc.sections[0].footer.paragraphs[0]
footer.text = "accvote  |  School Years, Year Levels & Elections Guide"
footer.alignment = WD_ALIGN_PARAGRAPH.CENTER
for run in footer.runs:
    run.font.size = Pt(8)
    run.font.color.rgb = MUTED


def shade(cell, fill):
    properties = cell._tc.get_or_add_tcPr()
    element = OxmlElement("w:shd")
    element.set(qn("w:val"), "clear")
    element.set(qn("w:fill"), fill)
    properties.append(element)


def heading(text, level=1):
    return doc.add_heading(text, level=level)


def body(text, bold_lead=None):
    paragraph = doc.add_paragraph()
    if bold_lead:
        lead = paragraph.add_run(bold_lead + " ")
        lead.bold = True
        lead.font.color.rgb = NAVY
    paragraph.add_run(text)
    return paragraph


def bullets(items):
    for item in items:
        paragraph = doc.add_paragraph(style="List Bullet")
        if isinstance(item, tuple):
            lead = paragraph.add_run(item[0])
            lead.bold = True
            paragraph.add_run(" " + item[1])
        else:
            paragraph.add_run(item)


def picture(filename, caption, width=6.4):
    doc.add_picture(os.path.join(HERE, filename), width=Inches(width))
    doc.paragraphs[-1].alignment = WD_ALIGN_PARAGRAPH.CENTER
    paragraph = doc.add_paragraph(caption)
    paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
    for run in paragraph.runs:
        run.font.size = Pt(8.5)
        run.font.color.rgb = MUTED
        run.font.italic = True
    paragraph.paragraph_format.space_after = Pt(10)


def make_table(headers, rows, widths):
    table = doc.add_table(rows=1, cols=len(headers))
    table.style = "Table Grid"
    table.alignment = WD_TABLE_ALIGNMENT.CENTER
    for index, text in enumerate(headers):
        cell = table.rows[0].cells[index]
        cell.text = ""
        run = cell.paragraphs[0].add_run(text)
        run.bold = True
        run.font.size = Pt(9.5)
        run.font.color.rgb = RGBColor(0xFF, 0xFF, 0xFF)
        shade(cell, NAVY_HEX)
    for row in rows:
        cells = table.add_row().cells
        for index, text in enumerate(row):
            cells[index].text = ""
            run = cells[index].paragraphs[0].add_run(text)
            run.font.size = Pt(9.5)
    for index, width in enumerate(widths):
        for row in table.rows:
            row.cells[index].width = Inches(width)
    return table


title_paragraph = doc.add_paragraph()
title_paragraph.alignment = WD_ALIGN_PARAGRAPH.CENTER
title_run = title_paragraph.add_run("School Years, Year Levels & Elections")
title_run.font.size = Pt(24)
title_run.font.bold = True
title_run.font.color.rgb = NAVY

subtitle = doc.add_paragraph()
subtitle.alignment = WD_ALIGN_PARAGRAPH.CENTER
subtitle_run = subtitle.add_run("How accvote manages official student records, year levels, and election days\nA guide for Aklan Catholic College election administrators")
subtitle_run.font.size = Pt(12)
subtitle_run.font.color.rgb = MUTED

edition = doc.add_paragraph()
edition.alignment = WD_ALIGN_PARAGRAPH.CENTER
edition_run = edition.add_run("accvote  •  November 2026")
edition_run.font.size = Pt(9.5)
edition_run.font.color.rgb = MUTED
edition.paragraph_format.space_after = Pt(16)

heading("1.  What a school year means")
body("A school year is a label such as “2026-2027.” It follows the calendar year: January 1 through December 31, 2026 belongs to “2026-2027.” January 1, 2027 begins “2027-2028.” There is no June cutover.")
body("The current school year is derived automatically from today's date in Manila time. When a new calendar year arrives, accvote creates that year's row and marks it current. Empty future years are not created early. School years with saved elections remain available in the election register's school-year selector.")
picture("fig1_school_year_calendar.png", "Figure 1. The school-year label changes on January 1, not in June.")

heading("2.  Official student records come first")
body("Administrators preload students individually or import them from CSV/XLSX. Each preloaded record contains the official full name, faculty, program, school year started, initial year level, access status, and lifecycle. Imported records are unregistered and have no password.")
body("School Year Started is an official roster field selected by the administrator. It is not decoded from the Student ID. The ID is exactly nine digits and is used only to find the existing record.")
bullets([
    ("Registration is activation.", "A student enters an existing ID, reviews the official details, chooses a year level if needed, and sets a password."),
    ("Official details are read-only.", "The student cannot replace their name, faculty, program, or school year started during activation."),
    ("Ineligible records cannot be claimed.", "Unknown, incomplete, suspended, dropped, graduated, and already-activated records are rejected."),
    ("Imports never overwrite.", "Existing IDs and later duplicates in the same spreadsheet are skipped with a row-numbered reason."),
])

heading("3.  Activation and year-level corrections")
body("A changed year level opens an accessible dialog inside the registration page. The student can keep the original level or confirm the update. The server independently requires the confirmation value before it activates the account, so the dialog is not the only safeguard.")
body("If a normal account's level changes during activation, accvote stores the repeating lifecycle. Normal logins therefore cannot overwrite the correction. Existing repeater lifecycle statuses are preserved. Activation remains available even while an election is ongoing.")
picture("fig2_year_level_computation.png", "Figure 2. Activation updates an official roster record; it does not self-register a new student.")

heading("4.  How year levels change after activation")
body("For a normal account, accvote computes the expected level from the official starting school year:")
formula = doc.add_paragraph()
formula.alignment = WD_ALIGN_PARAGRAPH.CENTER
formula_run = formula.add_run("Year level  =  (current school year − school year started)  +  1")
formula_run.bold = True
formula_run.font.size = Pt(12)
formula_run.font.color.rgb = NAVY
body("The level refreshes when the student next logs in. A student who started in 2024-2025 is 3rd Year during calendar year 2026 and 4th Year during calendar year 2027. The student does not need a manual promotion.")
make_table(
    ["Lifecycle", "Year-level behavior"],
    [
        ("Normal", "Computed from School Year Started at login and refreshed as the calendar changes."),
        ("Repeating / Undergrad repeating / Suspended-repeating", "Keeps the declared year level. It is not automatically advanced."),
        ("Dropped / Graduated", "Login is blocked."),
    ],
    [2.6, 4.1],
)
doc.add_paragraph()
picture("fig3_student_journey.png", "Figure 3. Normal advancement and a declared repeat follow different login rules.")
heading("Automatic graduation", 2)
body("A normal student beyond the four configured year levels is graduated and suspended at the next login attempt. The system assigns the final configured level, records the action in the activity log, and refuses access. An administrator corrects the official record or lifecycle if the graduation was caused by incorrect roster data.")
heading("Later student updates", 2)
body("Students may update their year level from the dashboard only when no election is ongoing. The update records the matching lifecycle so the declared level is preserved. Activation is intentionally different: a confirmed correction is allowed even during an ongoing election because the account is being claimed for the first time.")

heading("5.  How election days work")
body("New Election opens one shared setup for SSG and every faculty DSG organization. The administrator chooses one date and accvote applies the fixed 8:00 AM–5:00 PM Asia/Manila voting window. Every organization must be configured before Start election day is enabled; publication happens in one transaction.")
bullets([
    ("Four lifecycle states.", "Draft, Upcoming, Ongoing, and Ended. Request-time synchronization moves scheduled and ongoing records automatically."),
    ("One active election per organization.", "An organization cannot have another Upcoming or Ongoing election. An Ended election does not block a later election in the same school year."),
    ("One selected officer school year.", "The setup defaults to the current school year and can select another year that already has saved elections. It never automatically targets the upcoming year."),
    ("Student eligibility is current.", "Students vote at their current level and faculty. Per-position “Limit to see” restrictions may narrow a position to one year level."),
])
picture("fig4_election_target.png", "Figure 4. The officer school year is selected in setup; students see only current-school-year elections, and published tallies expire after one calendar month.")

heading("6.  What students see on the dashboard")
body("The student dashboard shows only elections targeted at the current calendar-derived school year. Upcoming and Ongoing elections follow that target; Ended elections remain in the dashboard, but their tallies appear only when the server-side publication rule allows them. Public results expire exactly one calendar month after end_date, and the January rollover hides the prior school year even if that window has not fully elapsed.")
make_table(
    ["Date", "Current school year", "Election target visible to students"],
    [
        ("November 2025", "2025-2026", "2025-2026"),
        ("January 2026", "2026-2027", "2026-2027"),
        ("November 2026", "2026-2027", "2026-2027"),
        ("January 2027", "2027-2028", "2027-2028"),
    ],
    [1.5, 1.8, 3.4],
)
body("If no election targets the current school year, the dashboard shows a next-election empty state. Results still obey each election's server-side visibility setting and one-month expiry. Drafts are never shown to students.")

heading("7.  Ties and result records")
body("A tie exists only when votes are available, the cutoff vote count is positive, and the first candidate outside the winning cutoff has the same count as the last winning candidate. Multiple winners are supported. A tie is a label on the election record, not a fifth lifecycle status. The tied seat remains unfilled; there is no special re-run workflow.")
body("Results & Reports offers General, School-wide SSG, and Faculty DSG scopes. General includes every candidate with election, position, ranking, name, and vote count, and starts each election on a separate printed page. SSG and DSG winners-only reports include all clear winners and may flow continuously. Print/preview is the only document action.")

heading("8.  The January rollover, step by step")
steps = [
    "January 1 — the current school-year label changes automatically. The new row is created only when that calendar year arrives.",
    "Students log in — each normal account recomputes its level. Repeaters keep their declared level; a normal account beyond four years is graduated and suspended.",
    "The election register keeps the new current year at the top and retains only other school years that already have saved elections.",
    "Student dashboards move to the new current school year. The prior year's elections and public tallies disappear from student surfaces; administrators retain them in the register and reports.",
]
for step in steps:
    doc.add_paragraph(step, style="List Number")

heading("9.  Who does what")
make_table(
    ["Handled automatically by accvote", "The administrator's manual jobs"],
    [
        ("Deriving the current school year from January 1", "Preloading and correcting official student records"),
        ("Recomputing normal year levels at login", "Confirming lifecycle changes supported by school records"),
        ("Graduating and suspending normal accounts past four years", "Reviewing and correcting mistaken graduation records"),
        ("Moving elections through Upcoming, Ongoing, and Ended", "Configuring every organization and starting the shared day"),
        ("Limiting student elections and public tallies to the current school year and one-month result window", "Reviewing tied results and leaving the tied seat unfilled"),
        ("Pruning eligible maintenance data once per Manila day", "Managing school-year-linked election records and reports"),
    ],
    [3.5, 3.2],
)
doc.add_paragraph()

heading("10.  Quick reference")
faqs = [
    ("When does the school year change?", "On January 1. Calendar year 2026 is school year 2026-2027 for the full year."),
    ("Can an administrator create 2027-2028 early?", "No. Empty future years are not created. The row appears when that calendar year arrives, unless a saved election already requires it."),
    ("Does the Student ID determine School Year Started?", "No. School Year Started comes from the official roster. The ID is an exact nine-digit lookup key."),
    ("Can a transferee activate at a different year level?", "Yes. The student can select another configured level and confirm it in the in-page dialog. A changed normal record becomes repeating."),
    ("Can a student change year level during voting?", "Not from the dashboard while an election is ongoing. A first-time activation correction is still allowed."),
    ("Does a new election automatically target next year?", "No. The administrator selects the officer school year during setup; the default is the current school year."),
    ("Can the same organization hold another election in one school year?", "Yes, after the previous election has ended. Only one Upcoming or Ongoing election per organization is allowed."),
    ("What happens when an election ties?", "The admin may rerun the entire organization election. Fresh ballots are used, and the original ballots and results remain intact."),
    ("Why did an old Ended election disappear from a student dashboard?", "Only elections targeted at the current school year are shown, and public tallies expire one calendar month after end_date. The record remains available to administrators."),
]
for question, answer in faqs:
    paragraph = doc.add_paragraph()
    run = paragraph.add_run(question)
    run.bold = True
    run.font.color.rgb = NAVY
    answer_paragraph = doc.add_paragraph(answer)
    answer_paragraph.paragraph_format.space_after = Pt(8)

doc.save(OUT_PATH)
print("saved:", OUT_PATH)
