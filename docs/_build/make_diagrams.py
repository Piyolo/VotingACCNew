import os

import matplotlib

matplotlib.use("Agg")
import matplotlib.pyplot as plt
from matplotlib.patches import FancyArrowPatch, FancyBboxPatch

OUT = os.path.dirname(os.path.abspath(__file__))

NAVY = "#183C36"
GREEN = "#2F7D62"
GOLD = "#D9A441"
PALE = "#EAF3EE"
GRAY = "#F4F6F5"
BORDER = "#CDD8D3"
INK = "#26352F"
MUTED = "#66766F"
RED = "#A7463C"
SLATE = "#81928B"

plt.rcParams["font.family"] = "DejaVu Sans"
plt.rcParams["text.color"] = INK


def canvas(width=12.4, height=5.8):
    fig, ax = plt.subplots(figsize=(width, height))
    ax.set_xlim(0, width)
    ax.set_ylim(0, height)
    ax.axis("off")
    return fig, ax


def card(ax, x, y, width, height, fill="white", edge=BORDER, radius=0.08, line_width=1.3):
    patch = FancyBboxPatch(
        (x, y),
        width,
        height,
        boxstyle=f"round,pad=0.01,rounding_size={radius}",
        facecolor=fill,
        edgecolor=edge,
        linewidth=line_width,
        zorder=2,
    )
    ax.add_patch(patch)
    return patch


def chip(ax, x, y, width, height, text, fill, color="white", size=10):
    card(ax, x, y, width, height, fill=fill, edge=fill, radius=0.06)
    ax.text(x + width / 2, y + height / 2, text, ha="center", va="center", color=color, fontsize=size, weight="bold", zorder=4)


def arrow(ax, start, end, color=GREEN, width=2.2):
    patch = FancyArrowPatch(start, end, arrowstyle="-|>", mutation_scale=17, color=color, linewidth=width, zorder=3)
    ax.add_patch(patch)


def title(ax, text, subtitle, height):
    ax.text(6.2, height - 0.36, text, ha="center", va="center", fontsize=17, weight="bold", color=NAVY)
    ax.text(6.2, height - 0.76, subtitle, ha="center", va="center", fontsize=10, color=MUTED)


def save(fig, filename):
    fig.savefig(os.path.join(OUT, filename), dpi=200, bbox_inches="tight", facecolor="white")
    plt.close(fig)


fig, ax = canvas(12.4, 5.5)
title(ax, "The school year follows the calendar year", "January 1 starts a new school-year label; the row is created only when that year arrives.", 5.5)

months = ["Dec\n2025"] + [f"{month}\n2026" for month in ["Jan", "Feb", "Mar", "Apr", "May", "Jun", "Jul", "Aug", "Sep", "Oct", "Nov", "Dec"]] + ["Jan\n2027"]
month_width = 0.76
gap = 0.075
start_x = 0.52
row_y = 3.15
for index, label in enumerate(months):
    x = start_x + index * (month_width + gap)
    if index == 0:
        fill, color = SLATE, "white"
    elif index == len(months) - 1:
        fill, color = GOLD, NAVY
    else:
        fill, color = GREEN, "white"
    card(ax, x, row_y, month_width, 0.82, fill=fill, edge="white", radius=0.025, line_width=1)
    ax.text(x + month_width / 2, row_y + 0.41, label, ha="center", va="center", fontsize=8.2, weight="bold", color=color, linespacing=1.15)

for index, label, color in [(0, "SY 2025-2026", SLATE), (1, "SY 2026-2027", GREEN), (13, "SY 2027-2028", GOLD)]:
    x = start_x + index * (month_width + gap)
    width = month_width if index != 1 else month_width * 12 + gap * 11
    ax.plot([x, x + width], [4.16, 4.16], color=color, linewidth=2.5, solid_capstyle="round")
    ax.text(x + width / 2, 4.39, label, ha="center", fontsize=10.5, weight="bold", color=color)

for index in (1, 13):
    cut_x = start_x + index * (month_width + gap) - gap / 2
    ax.plot([cut_x, cut_x], [2.91, 4.08], color=GOLD, linewidth=2, linestyle=(0, (4, 3)), zorder=4)
    ax.text(cut_x, 2.73, "January 1", ha="center", va="top", fontsize=9, weight="bold", color=GOLD)

examples = [
    ("November 30, 2025", "SY 2025-2026"),
    ("January 1, 2026", "SY 2026-2027"),
    ("November 30, 2026", "SY 2026-2027"),
    ("January 1, 2027", "SY 2027-2028"),
]
example_width = 2.75
for index, (date, school_year) in enumerate(examples):
    x = 0.55 + index * (example_width + 0.22)
    fill = "#FDF7E9" if index in (1, 3) else GRAY
    edge = GOLD if index in (1, 3) else BORDER
    card(ax, x, 0.65, example_width, 1.25, fill=fill, edge=edge)
    ax.text(x + example_width / 2, 1.52, date, ha="center", fontsize=10, weight="bold", color=NAVY)
    ax.text(x + example_width / 2, 1.05, school_year, ha="center", fontsize=11, weight="bold", color=GREEN if index not in (1, 3) else GOLD)

save(fig, "fig1_school_year_calendar.png")

fig, ax = canvas(12.4, 5.4)
title(ax, "Activation starts with the official roster", "The Student ID finds a preloaded record; it does not create an account or decode the start year.", 5.4)

steps = [
    ("1", "Student ID", "Enter the nine-digit ID\nfrom the school roster.", "202610001"),
    ("2", "Official roster", "Full name\nFaculty and program\nSchool year started\nYear level", "Read-only details"),
    ("3", "Activate account", "Choose the year level\nSet a new password\nConfirm the password", "Editable level only"),
]
card_width = 3.45
for index, (number, heading, body, footer) in enumerate(steps):
    x = 0.55 + index * 4.03
    card(ax, x, 2.05, card_width, 2.25, fill=PALE if index == 2 else "white", edge=GREEN if index == 2 else BORDER, line_width=1.6 if index == 2 else 1.3)
    chip(ax, x + 0.22, 3.75, 0.48, 0.34, number, GREEN if index == 2 else NAVY, size=10)
    ax.text(x + 0.84, 3.91, heading, ha="left", va="center", fontsize=12.5, weight="bold", color=NAVY)
    ax.text(x + 0.28, 3.35, body, ha="left", va="top", fontsize=10, color=INK, linespacing=1.5)
    ax.text(x + card_width / 2, 2.30, footer, ha="center", fontsize=9.5, weight="bold", color=GREEN if index == 2 else MUTED)
    if index < 2:
        arrow(ax, (x + card_width + 0.10, 3.15), (x + card_width + 0.46, 3.15))

card(ax, 0.55, 0.48, 11.30, 1.10, fill=NAVY, edge=NAVY)
ax.text(0.86, 1.25, "Confirm year level", ha="left", va="center", fontsize=12, weight="bold", color="white")
ax.text(0.86, 0.84, "Changed levels require an in-page dialog\nand server-side confirmation.", ha="left", va="center", fontsize=9.2, color="#DDEBE5", linespacing=1.25)
chip(ax, 7.35, 0.76, 1.85, 0.48, "Unchanged: normal", GREEN, size=9)
chip(ax, 9.43, 0.76, 2.05, 0.48, "Changed: repeating", GOLD, color=NAVY, size=9)

save(fig, "fig2_year_level_computation.png")

fig, ax = canvas(12.4, 6.0)
title(ax, "Normal accounts advance; repeaters keep their declared level", "Example: both students started in school year 2024-2025.", 6.0)

columns = ["December 2025", "January 1, 2026", "January 1, 2027", "January 1, 2028", "Next login"]
column_width = 1.98
column_gap = 0.16
column_start = 1.38
for index, label in enumerate(columns):
    x = column_start + index * (column_width + column_gap)
    chip(ax, x, 4.42, column_width, 0.45, label, NAVY, size=9)

chip(ax, 0.12, 3.26, 1.08, 0.64, "Normal\naccount", GREEN, size=9)
chip(ax, 0.12, 1.52, 1.08, 0.64, "Repeater\naccount", GOLD, color=NAVY, size=9)

normal = [
    ("2nd Year", "computed", GREEN, PALE),
    ("3rd Year", "recomputed", GREEN, PALE),
    ("4th Year", "recomputed", GREEN, PALE),
    ("Past 4 years", "blocked at login", RED, "#FBEDEA"),
    ("Auto-graduated", "access ends", RED, "#FBEDEA"),
]
repeater = [
    ("2nd Year", "declared", GOLD, "#FDF7E9"),
    ("2nd Year", "preserved", GOLD, "#FDF7E9"),
    ("2nd Year", "preserved", GOLD, "#FDF7E9"),
    ("2nd Year", "preserved", GOLD, "#FDF7E9"),
    ("2nd Year", "no auto-bump", GOLD, "#FDF7E9"),
]
for lane_y, values in [(3.22, normal), (1.48, repeater)]:
    for index, (level, note, color, fill) in enumerate(values):
        x = column_start + index * (column_width + column_gap)
        card(ax, x, lane_y, column_width, 0.94, fill=fill, edge=color)
        ax.text(x + column_width / 2, lane_y + 0.60, level, ha="center", va="center", fontsize=11.5, weight="bold", color=color)
        ax.text(x + column_width / 2, lane_y + 0.25, note, ha="center", va="center", fontsize=8.5, color=MUTED)

ax.text(6.2, 0.65, "Normal levels refresh at login. A confirmed level correction stores the repeating lifecycle,\nso later logins preserve the school's official repeat record.", ha="center", va="center", fontsize=9.5, color=MUTED, linespacing=1.4, style="italic")

save(fig, "fig3_student_journey.png")

fig, ax = canvas(12.4, 6.0)
title(ax, "One election record, one selected school year", "The administrator chooses the officer school year; the system does not invent a future target.", 6.0)

card(ax, 0.45, 3.30, 5.25, 1.82)
ax.text(0.75, 4.78, "Shared election day", ha="left", fontsize=12.5, weight="bold", color=NAVY)
ax.text(0.75, 4.37, "SSG + every faculty DSG", ha="left", fontsize=10.5, weight="bold", color=GREEN)
ax.text(0.75, 3.94, "One date  |  8:00 AM-5:00 PM Manila", ha="left", fontsize=9.5, color=INK)
ax.text(0.75, 3.58, "Start only after every organization is configured.", ha="left", fontsize=9, color=MUTED, style="italic")

arrow(ax, (5.88, 4.20), (6.55, 4.20), color=GOLD, width=2.8)

card(ax, 6.72, 3.30, 5.23, 1.82, fill=PALE, edge=GREEN, line_width=1.7)
ax.text(7.02, 4.78, "Selected officer school year", ha="left", fontsize=12.5, weight="bold", color=NAVY)
chip(ax, 7.02, 4.04, 2.05, 0.47, "SY 2026-2027", GREEN, size=10)
ax.text(9.30, 4.28, "chosen in setup", ha="left", va="center", fontsize=9, color=MUTED)
for index, label in enumerate(["Upcoming", "Ongoing", "Ended"]):
    chip(ax, 7.02 + index * 1.52, 3.50, 1.35, 0.34, label, NAVY if index < 2 else SLATE, size=8.5)

card(ax, 0.45, 0.62, 5.75, 2.05, fill=GRAY)
ax.text(0.75, 2.34, "What students see", ha="left", fontsize=12, weight="bold", color=NAVY)
ax.text(0.75, 1.88, "Upcoming and Ongoing", ha="left", fontsize=10.5, weight="bold", color=GREEN)
ax.text(0.75, 1.50, "Only for the current officer school year.", ha="left", fontsize=9, color=MUTED)
ax.text(0.75, 1.09, "Ended results", ha="left", fontsize=10.5, weight="bold", color=GREEN)
ax.text(0.75, 0.76, "Current year; public for one month after close.", ha="left", fontsize=9, color=MUTED)

card(ax, 6.45, 0.62, 5.50, 2.05, fill="#FDF7E9", edge=GOLD)
ax.text(6.75, 2.34, "If an ended election has a tie", ha="left", fontsize=12, weight="bold", color=NAVY)
ax.text(6.75, 1.84, "Seat unfilled", ha="left", fontsize=11, weight="bold", color=GOLD)
ax.text(8.40, 1.84, "at the tied cutoff.", ha="left", fontsize=10, color=INK)
ax.text(6.75, 1.31, "Original ballots and results stay intact.", ha="left", fontsize=9.5, color=INK)
ax.text(6.75, 0.88, "No special re-run action is created.", ha="left", fontsize=9, color=MUTED, style="italic")

save(fig, "fig4_election_target.png")

print("saved school-year diagrams")
