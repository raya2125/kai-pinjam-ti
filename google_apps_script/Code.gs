const SHEET_NAME = 'Rekap Peminjaman';
const HEADER_ROW = 7;
const DATA_START_ROW = 8;

const HEADERS = [
  'Kode Pinjam',
  'Nama Peminjam',
  'Alat yang Dipinjam',
  'Waktu Peminjaman',
  'Kapan Akan Dikembalikan',
  'Status Pengembalian',
  'Tanggal Dikembalikan',
  'Keperluan / Catatan'
];

function getTargetSheet_() {
  const ss = SpreadsheetApp.getActiveSpreadsheet();
  let sh = ss.getSheetByName(SHEET_NAME);
  if (!sh) {
    sh = ss.insertSheet(SHEET_NAME);
  }
  return sh;
}

function setupTemplate() {
  const sh = getTargetSheet_();
  sh.setHiddenGridlines(true);

  const widths = [135, 220, 260, 175, 175, 165, 160, 280];
  widths.forEach((w, i) => sh.setColumnWidth(i + 1, w));

  sh.getRange('A1:H1').merge()
    .setValue('PT KERETA API INDONESIA (PERSERO) • DIVRE III PALEMBANG')
    .setBackground('#0C2254')
    .setFontColor('#FFFFFF')
    .setFontFamily('Arial')
    .setFontSize(14)
    .setFontWeight('bold')
    .setHorizontalAlignment('left')
    .setVerticalAlignment('middle');
  sh.setRowHeight(1, 38);

  sh.getRange('A2:H2').merge()
    .setValue('Rekap Peminjaman & Pengembalian Perangkat TI (Tersinkron Otomatis dari Aplikasi Pinjam TI)')
    .setBackground('#F0642B')
    .setFontColor('#FFFFFF')
    .setFontFamily('Arial')
    .setFontSize(10)
    .setFontWeight('bold')
    .setHorizontalAlignment('left')
    .setVerticalAlignment('middle');
  sh.setRowHeight(2, 24);

  sh.setRowHeight(3, 12);

  const kpiCards = [
    { labelRange: 'A4:B4', valRange: 'A5:B5', label: 'TOTAL PEMINJAMAN', formula: '=COUNTA(A8:A)', color: '#0C2254', bg: '#F1F5F9' },
    { labelRange: 'C4:D4', valRange: 'C5:D5', label: 'SUDAH DIKEMBALIKAN', formula: '=COUNTIF(F8:F,"Sudah Dikembalikan")', color: '#15803D', bg: '#EAF8EF' },
    { labelRange: 'E4:F4', valRange: 'E5:F5', label: 'BELUM DIKEMBALIKAN', formula: '=COUNTIF(F8:F,"Belum Dikembalikan")', color: '#B91C1C', bg: '#FDECEC' },
    { labelRange: 'G4:H4', valRange: 'G5:H5', label: 'PEMBARUAN TERAKHIR', formula: '=IF(COUNTA(A8:A)=0,"-",NOW())', color: '#1E293B', bg: '#F8FAFC', fmt: 'dd/mm/yyyy hh:mm' }
  ];

  kpiCards.forEach((c) => {
    sh.getRange(c.labelRange).merge()
      .setValue(c.label)
      .setBackground(c.bg)
      .setFontColor('#475569')
      .setFontSize(9)
      .setFontWeight('bold')
      .setHorizontalAlignment('center')
      .setVerticalAlignment('bottom')
      .setBorder(true, true, false, true, false, false, '#CBD5E1', SpreadsheetApp.BorderStyle.SOLID);

    const valCell = sh.getRange(c.valRange).merge()
      .setFormula(c.formula)
      .setBackground(c.bg)
      .setFontColor(c.color)
      .setFontSize(c.fmt ? 12 : 20)
      .setFontWeight('bold')
      .setHorizontalAlignment('center')
      .setVerticalAlignment('middle')
      .setBorder(false, true, true, true, false, false, '#CBD5E1', SpreadsheetApp.BorderStyle.SOLID);

    if (c.fmt) {
      valCell.setNumberFormat(c.fmt);
    }
  });
  sh.setRowHeight(4, 22);
  sh.setRowHeight(5, 36);
  sh.setRowHeight(6, 12);

  const headerRange = sh.getRange(HEADER_ROW, 1, 1, HEADERS.length);
  headerRange
    .setValues([HEADERS])
    .setBackground('#162B5E')
    .setFontColor('#FFFFFF')
    .setFontSize(10)
    .setFontWeight('bold')
    .setHorizontalAlignment('left')
    .setVerticalAlignment('middle')
    .setWrap(true);
  sh.setRowHeight(HEADER_ROW, 32);

  sh.setFrozenRows(HEADER_ROW);
  if (sh.getFilter()) {
    sh.getFilter().remove();
  }
  sh.getRange(HEADER_ROW, 1, 100, HEADERS.length).createFilter();

  const statusRange = sh.getRange('F8:F500');
  const rules = [
    SpreadsheetApp.newConditionalFormatRule()
      .whenTextEqualTo('Sudah Dikembalikan')
      .setBackground('#DCFCE7')
      .setFontColor('#166534')
      .setBold(true)
      .setRanges([statusRange])
      .build(),
    SpreadsheetApp.newConditionalFormatRule()
      .whenTextEqualTo('Belum Dikembalikan')
      .setBackground('#FEE2E2')
      .setFontColor('#991B1B')
      .setBold(true)
      .setRanges([statusRange])
      .build()
  ];
  sh.setConditionalFormatRules(rules);

  const existing = sh.getRange(DATA_START_ROW, 1, 500, HEADERS.length);
  existing.setVerticalAlignment('middle').setWrap(true).setFontSize(10);
}

function findRowByCode_(sh, loanCode) {
  const lastRow = sh.getLastRow();
  if (lastRow < DATA_START_ROW) return -1;
  const codes = sh.getRange(DATA_START_ROW, 1, lastRow - DATA_START_ROW + 1, 1).getValues();
  for (let i = 0; i < codes.length; i++) {
    if (String(codes[i][0]).trim() === String(loanCode).trim()) {
      return DATA_START_ROW + i;
    }
  }
  return -1;
}

function styleDataRow_(sh, rowNum) {
  const bg = rowNum % 2 === 0 ? '#FFFFFF' : '#F8FAFC';
  sh.getRange(rowNum, 1, 1, HEADERS.length)
    .setBackground(bg)
    .setFontColor('#0F172A')
    .setFontSize(10)
    .setVerticalAlignment('middle')
    .setWrap(true)
    .setBorder(true, true, true, true, true, true, '#E2E8F0', SpreadsheetApp.BorderStyle.SOLID);
  sh.getRange(rowNum, 6).setHorizontalAlignment('center');
  sh.setRowHeight(rowNum, 28);
}

function jsonOut_(obj) {
  return ContentService
    .createTextOutput(JSON.stringify(obj))
    .setMimeType(ContentService.MimeType.JSON);
}

function doGet() {
  return jsonOut_({
    ok: true,
    service: 'KAI Divre III Pinjam TI - Google Sheets Sync',
    sheet: SHEET_NAME
  });
}

function doPost(e) {
  try {
    const body = JSON.parse((e && e.postData && e.postData.contents) ? e.postData.contents : '{}');
    const loanCode = String(body.loan_code || '').trim();
    if (!loanCode) {
      return jsonOut_({ ok: false, error: 'loan_code required' });
    }

    const sh = getTargetSheet_();
    if (String(sh.getRange(HEADER_ROW, 1).getValue()) !== HEADERS[0]) {
      setupTemplate();
    }

    if (body.action === 'delete') {
      const delRow = findRowByCode_(sh, loanCode);
      if (delRow > 0) {
        sh.deleteRow(delRow);
      }
      return jsonOut_({ ok: true, action: 'deleted', loan_code: loanCode });
    }

    const rowData = [
      loanCode,
      String(body.borrower || ''),
      String(body.device || ''),
      String(body.borrowed_at || ''),
      String(body.due_date || ''),
      String(body.return_status || 'Belum Dikembalikan'),
      String(body.returned_at || '-'),
      String(body.note || '-')
    ];

    let rowNum = findRowByCode_(sh, loanCode);
    if (rowNum < 0) {
      rowNum = Math.max(DATA_START_ROW, sh.getLastRow() + 1);
    }

    sh.getRange(rowNum, 1, 1, HEADERS.length).setValues([rowData]);
    styleDataRow_(sh, rowNum);

    return jsonOut_({ ok: true, action: 'upserted', row: rowNum, loan_code: loanCode });
  } catch (err) {
    return jsonOut_({ ok: false, error: String(err) });
  }
}
