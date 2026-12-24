"""Erzeugt die Beispiel-Arbeitsmappen für die Tests (erfundene Daten, gleicher Aufbau wie die Vorlagen einer Schule).

Aufruf (aus dem Repo): python3 tests/Fixtures/make_fixtures.py
Benötigt openpyxl. Die erzeugten Dateien liegen im Repo; neu erzeugen nur, wenn sich der Aufbau ändert.
"""
import datetime
import os

from openpyxl import Workbook
from openpyxl.comments import Comment
from openpyxl.formatting.rule import CellIsRule
from openpyxl.styles import Font, PatternFill

HERE = os.path.dirname(os.path.abspath(__file__))
CHF = '_ "CHF"\\ * #,##0.00_ ;_ "CHF"\\ * \\-#,##0.00_ ;_ "CHF"\\ * "-"??_ ;_ @_ '
CENTERS = [('2130', 'Nord', 'Schulhaus Nord'), ('2230', 'Süd', 'Schulhaus Süd'), ('2730', 'Verwaltung', 'Schulverwaltung')]
ACCOUNTS = [('3100', 'Büromaterial'), ('3104', 'Lehrmittel'), ('3113', 'Anschaffung Hardware')]


def ledger():
    wb = Workbook()
    ov = wb.active
    ov.title = 'Übersicht'
    ov['F2'] = 2026
    for col, text in zip('BDEFGH', ['Schulhaus', 'Kontonummer', 'Name', 'Budget', 'Effektive Ausgaben', 'Restbetrag']):
        ov[f'{col}3'] = text
        ov[f'{col}3'].font = Font(bold=True)
    ov['B4'] = datetime.datetime(2026, 1, 1)
    ov['B4'].number_format = 'dd.mm.yyyy'
    ov['D4'] = '=TODAY()'
    row = 5
    budgets = {('2130', '3100'): 1000, ('2130', '3104'): 5000, ('2130', '3113'): 20000,
               ('2230', '3100'): 1000, ('2230', '3104'): 5000, ('2230', '3113'): 15000,
               ('2730', '3100'): 500, ('2730', '3104'): 0, ('2730', '3113'): 8000}
    for code, short, location in CENTERS:
        ov[f'B{row}'] = location
        row += 1
        for nature, name in ACCOUNTS:
            sheet = f'{code}.{nature}'
            ov[f'B{row}'] = short
            ov[f'C{row}'] = int(code)
            ov[f'D{row}'] = f'{sheet}.00'
            ov[f'E{row}'] = name
            ov[f'F{row}'] = f"='{sheet}'!C8"
            ov[f'G{row}'] = f"='{sheet}'!C9"
            ov[f'H{row}'] = f'=F{row}-G{row}'
            for c in 'FGH':
                ov[f'{c}{row}'].number_format = CHF
            account_sheet(wb, code, short, nature, name, budgets[(code, nature)])
            row += 1
    ov[f'B{row}'] = 'Gesamttotal'
    ov[f'F{row}'] = '=SUM(F5:F%d)' % (row - 1)
    ov[f'G{row}'] = '=SUM(G5:G%d)' % (row - 1)
    ov[f'H{row}'] = '=F%d-G%d' % (row, row)
    wb.save(os.path.join(HERE, 'abrechnung-beispiel.xlsx'))


def account_sheet(wb, code, short, nature, name, budget):
    ws = wb.create_sheet(f'{code}.{nature}')
    ws['A1'] = 'zurück zur Übersicht'
    ws['A1'].hyperlink = "#'Übersicht'!A1"
    ws.merge_cells('A1:B2')
    ws['A4'] = f'{short} - {name}'
    ws['A4'].font = Font(bold=True, size=14)
    ws['A6'] = 'Konto'
    ws['B6'] = f'{code}.{nature}.00'
    ws['J6'] = 'KJ 2026'
    ws['A8'], ws['C8'] = 'Budget', budget
    ws['A9'], ws['C9'] = 'effektive Ausgaben', '=E27'
    ws['A10'], ws['C10'] = 'geplante jährliche Ausgaben', '=F27'
    ws['A11'], ws['C11'] = 'Restlicher Betrag (Effektiv)', '=C8-C9'
    for c in range(8, 12):
        ws[f'C{c}'].number_format = CHF
    headers = ['Datum', 'Lieferant', 'Rechnungsnummer', 'Produkt', 'effektive Kosten', 'geplante Kosten', 'Kreditkarte', 'Kürzel', 'Beschluss oder Antrag', 'Bemerkung', 'Link zum Beleg']
    if nature == '3113':
        headers = headers[:7] + ['PICTS'] + headers[7:9] + ['Bemerkung / Seriennummer', 'Link zum Beleg']
    for i, text in enumerate(headers):
        cell = ws.cell(13, i + 1, text)
        cell.font = Font(bold=True)
        cell.fill = PatternFill('solid', fgColor='DDEBF7')
    for r in range(14, 25):
        ws[f'A{r}'].number_format = 'mm-dd-yy'
        ws[f'E{r}'].number_format = CHF
        ws[f'F{r}'].number_format = CHF
    ws['A25'] = 'Differenz'
    ws['A27'] = 'Total Ausgaben'
    ws['E27'] = '=(SUM(E14:E24))-E25'
    ws['F27'] = '=SUM(F14:F25)'
    ws['E27'].number_format = CHF
    ws.conditional_formatting.add('C11', CellIsRule(operator='lessThan', formula=['0'], fill=PatternFill('solid', bgColor='FFC7CE')))
    if code == '2130' and nature == '3104':
        link_col = len(headers)
        rows = [
            (datetime.datetime(2026, 2, 3), 'Lehrmittelverlag Beispiel', 100231, 'Lizenzen Mathematik Klasse 1a', 420.5, 'ab', 'Total CHF 841.00 – 50:50 Nord/Süd', 'https://example.org/belege/2026-02-03_lizenzen.pdf'),
            (datetime.datetime(2026, 3, 9), 'Lernplattform AG', 'INV-2026-0007', 'Jahreslizenz Lernplattform', 1250, 'ab', None, None),
            (datetime.datetime(2026, 4, 1), 'Lehrmittelverlag Beispiel', 100542, 'Gutschrift RG 100231', -20.5, 'ab', None, None),
        ]
        for i, (d, supplier, number, product, amount, initials, note, url) in enumerate(rows):
            r = 14 + i
            ws[f'A{r}'] = d
            ws[f'B{r}'] = supplier
            ws[f'C{r}'] = number
            ws[f'D{r}'] = product
            ws[f'E{r}'] = amount
            ws[f'H{r}'] = initials
            ws[f'J{r}'] = note
            ws.cell(r, link_col, f'{d:%Y-%m-%d}_{supplier}.pdf')
            if url:
                ws.cell(r, link_col).hyperlink = url
        ws['G15'] = 'X'
    if code == '2230' and nature == '3100':
        ws['C9'] = 0   # fester Wert statt Summe (Fehler wie in echten Vorlagen)


def budget():
    wb = Workbook()
    helper = wb.active
    helper.title = 'Hilfstabelle'
    helper['B1'] = 'Budget 2027'
    for col, value in zip('DEF', [2130, 2230, 2730]):
        helper[f'{col}5'] = value
    for col, text in zip('HJKLMNOPQRS', ['Bemerkung', 'Abweichung', 'Menge', 'Kosten', 'Faktor', 'Jahreskosten', 'Kosten', 'NORD', 'SÜD', 'SV', 'Check']):
        helper[f'{col}5'] = text
    units = []
    for code, short, _ in CENTERS:
        ws = wb.create_sheet(f'{code} Fachstelle {short}')
        units.append(ws)
        ws['C1'] = 'Budget 2027'
        for col, year, kind in [('E', '2027', 'Budget'), ('F', 2026, 'Budget'), ('G', 'Differenz', 'Budget'), ('H', '2025', 'Rechnung')]:
            ws[f'{col}1'] = year
            ws[f'{col}2'] = kind
    total = wb.create_sheet('xx30 Total')
    total['C1'] = 'Budget 2027'
    blocks = [
        ('3100.00', 'Büromaterial', [('Toner', 10, 70, 1, (0.5, 0.5, 0)), ('Papier', 1, 1200, 1, (0.4, 0.4, 0.2)), ('-', None, None, None, None)]),
        ('3113.00', 'Anschaffung Hardware', [('Ersatz Notebooks', 6, 1500, 1, (0.5, 0.5, 0)), ('Ersatz Beamer', 2, 900, 1, (0.5, 0.5, 0)), ('Server', 1, 6000, 1, (0, 0, 1)), ('-', None, None, None, None)]),
    ]
    row = 8
    for account, name, positions in blocks:
        helper[f'B{row}'] = f'xx30.{account} {name}'
        for i, (code, _, _) in enumerate(CENTERS):
            units[i][f'C{row}'] = f'{code}.{account} {name}'
        total[f'C{row}'] = f'xx30.{account} {name}'
        first = row + 1
        for p, (label, qty, cost, factor, shares) in enumerate(positions):
            r = row + 1 + p
            helper[f'B{r}'] = label
            if qty is not None:
                helper[f'K{r}'], helper[f'L{r}'], helper[f'M{r}'] = qty, cost, factor
                helper[f'N{r}'] = f'=K{r}*L{r}*M{r}'
                for col, share in zip('PQR', shares):
                    helper[f'{col}{r}'] = share
                helper[f'S{r}'] = f'=P{r}+Q{r}+R{r}'
                for col, share_col in zip('DEF', 'PQR'):
                    helper[f'{col}{r}'] = f'=$N{r}*{share_col}{r}'
            for i, ws in enumerate(units):
                ws[f'A{r}'] = p + 1
                ws[f'C{r}'] = f'=P{r}'
                ws[f'P{r}'] = f'=Hilfstabelle!B{r}'
                ws[f'Q{r}'] = f'=Hilfstabelle!{"DEF"[i]}{r}'
                if qty is not None:
                    ws[f'E{r}'] = round(qty * cost * factor * shares[i])
                    ws[f'F{r}'] = round(qty * cost * factor * shares[i] * 0.9)
                ws[f'G{r}'] = f'=E{r}-F{r}'
            total[f'C{r}'] = f'=P{r}'
            total[f'E{r}'] = '=' + '+'.join(f"'{u.title}'!E{r}" for u in units)
        last = row + len(positions)
        helper[f'B{last + 1}'] = 'Total'
        total[f'C{last + 1}'] = 'Total'
        total[f'E{last + 1}'] = f'=SUM(E{first}:E{last})'
        for ws in units:
            ws[f'C{last + 1}'] = 'Total'
            for col in 'EFH':
                ws[f'{col}{last + 1}'] = f'=SUM({col}{first}:{col}{last})'
            ws.conditional_formatting.add(f'Q{first}:Q{last}', CellIsRule(operator='greaterThan', formula=[f'E{first}'], fill=PatternFill('solid', bgColor='FFEB9C')))
        row = last + 3
    helper['B9'].comment = Comment('Toner für Zimmerdrucker', 'Beispiel')
    wb.save(os.path.join(HERE, 'budget-beispiel.xlsx'))


if __name__ == '__main__':
    ledger()
    budget()
    print('Beispiel-Arbeitsmappen erzeugt.')
