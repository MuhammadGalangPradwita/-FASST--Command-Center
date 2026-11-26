/**
 * Sinkronisasi Data Relawan FASST -> Google Sheets (dashboard Jenderal).
 * Tempel seluruh file ini di Extensions > Apps Script pada spreadsheet tujuan.
 * Panduan lengkap: deploy/google-sheets/README.md
 */

const API_URL = 'https://quickcountfast.site/api/sheets/relawan';
const AUTO_REFRESH_MINUTES = 5;
const HEADER_COLOR = '#0d5c4d';
const NOTE = 'Diperbarui otomatis dari quickcountfast.site. Jangan diedit manual: perubahan akan tertimpa.';

function onOpen() {
  SpreadsheetApp.getUi()
    .createMenu('FASST')
    .addItem('Refresh Sekarang', 'refreshNow')
    .addSeparator()
    .addItem('Atur Koneksi (Token)', 'setupToken')
    .addItem('Aktifkan Auto-Refresh (tiap ' + AUTO_REFRESH_MINUTES + ' menit)', 'enableAutoRefresh')
    .addItem('Matikan Auto-Refresh', 'disableAutoRefresh')
    .addToUi();
}

function setupToken() {
  const ui = SpreadsheetApp.getUi();
  const res = ui.prompt(
    'Token Google Sheets FASST',
    'Tempel token dari server (php artisan sheets:token):',
    ui.ButtonSet.OK_CANCEL,
  );
  if (res.getSelectedButton() !== ui.Button.OK) return;

  const token = res.getResponseText().trim();
  if (!token) {
    ui.alert('Token kosong, koneksi tidak diubah.');
    return;
  }

  const props = PropertiesService.getScriptProperties();
  props.setProperty('SHEETS_TOKEN', token);
  props.deleteProperty('LAST_VERSION');
  refreshNow();
}

function refreshNow() {
  const ui = SpreadsheetApp.getUi();
  try {
    const data = syncRelawan_(true);
    const s = data.summary;
    SpreadsheetApp.getActive().toast(
      s.pic + ' PIC, ' + s.mc + ' MC, ' + s.anggota + ' anggota (total ' + s.total + ').',
      'Data relawan diperbarui',
      5,
    );
  } catch (err) {
    ui.alert('Gagal memperbarui data', String(err.message || err), ui.ButtonSet.OK);
  }
}

/** Dipanggil trigger berkala. Error dilempar agar tercatat di Executions Apps Script. */
function autoRefresh() {
  syncRelawan_(false);
}

function enableAutoRefresh() {
  disableAutoRefresh_();
  ScriptApp.newTrigger('autoRefresh').timeBased().everyMinutes(AUTO_REFRESH_MINUTES).create();
  refreshNow();
  SpreadsheetApp.getUi().alert(
    'Auto-refresh aktif: data diperbarui setiap ' + AUTO_REFRESH_MINUTES + ' menit, walaupun sheet ini tidak dibuka.',
  );
}

function disableAutoRefresh() {
  const removed = disableAutoRefresh_();
  SpreadsheetApp.getUi().alert(removed ? 'Auto-refresh dimatikan.' : 'Auto-refresh memang belum aktif.');
}

function disableAutoRefresh_() {
  let removed = 0;
  ScriptApp.getProjectTriggers()
    .filter((t) => t.getHandlerFunction() === 'autoRefresh')
    .forEach((t) => {
      ScriptApp.deleteTrigger(t);
      removed += 1;
    });
  return removed;
}

function fetchRelawan_() {
  const token = PropertiesService.getScriptProperties().getProperty('SHEETS_TOKEN');
  if (!token) throw new Error('Token belum diatur. Buka menu FASST > Atur Koneksi (Token).');

  const res = UrlFetchApp.fetch(API_URL, {
    headers: { 'X-Sheets-Token': token, Accept: 'application/json' },
    muteHttpExceptions: true,
  });
  const code = res.getResponseCode();
  let body;
  try {
    body = JSON.parse(res.getContentText());
  } catch (e) {
    throw new Error('Server mengirim respons yang tidak dikenali (HTTP ' + code + ').');
  }
  if (code !== 200 || !body.success) {
    throw new Error((body && body.message) || 'Server menolak permintaan (HTTP ' + code + ').');
  }
  return body;
}

/** force=true menulis ulang semua sheet walau data tidak berubah sejak sinkronisasi terakhir. */
function syncRelawan_(force) {
  const data = fetchRelawan_();
  const ss = SpreadsheetApp.getActive();
  const props = PropertiesService.getScriptProperties();

  if (force || props.getProperty('LAST_VERSION') !== data.version) {
    data.sheets.forEach((def) => writeTable_(ss, def));
    props.setProperty('LAST_VERSION', data.version);
  }
  writeSummary_(ss, data);
  return data;
}

function getOrCreateSheet_(ss, name, index) {
  const sheet = ss.getSheetByName(name) || ss.insertSheet(name, Math.min(index, ss.getNumSheets()));
  // Peringatan saat ada yang mencoba mengedit (tetap bisa dibaca & difilter)
  if (sheet.getProtections(SpreadsheetApp.ProtectionType.SHEET).length === 0) {
    sheet.protect().setDescription(NOTE).setWarningOnly(true);
  }
  return sheet;
}

function writeSummary_(ss, data) {
  const sheet = getOrCreateSheet_(ss, 'Ringkasan', 0);
  const s = data.summary;
  sheet.clear();
  sheet
    .getRange(1, 1, 11, 2)
    .setValues([
      ['Data Relawan FASST', ''],
      ['Data per ' + data.generated_at + ' WIB', ''],
      [NOTE, ''],
      ['', ''],
      ['Kategori', 'Jumlah'],
      ['PIC Wilayah', s.pic],
      ['MC Koordinator', s.mc],
      ['Anggota', s.anggota],
      ['Total Relawan', s.total],
      ['', ''],
      ['Data dilewati (bukan nama orang)', s.skipped],
    ]);
  sheet.getRange('A1').setFontSize(14).setFontWeight('bold').setFontColor(HEADER_COLOR);
  sheet.getRange('A2:A3').setFontStyle('italic').setFontColor('#64748b');
  sheet.getRange('A5:B5').setFontWeight('bold').setFontColor('#ffffff').setBackground(HEADER_COLOR);
  sheet.getRange('A9:B9').setFontWeight('bold');
  sheet.getRange('A11:B11').setFontColor('#64748b');
  sheet.setColumnWidth(1, 260);
  sheet.setColumnWidth(2, 120);
}

function writeTable_(ss, def) {
  const sheet = getOrCreateSheet_(ss, def.name, ss.getNumSheets());
  const cols = def.columns.length;
  const rows = def.rows;

  const filter = sheet.getFilter();
  if (filter) filter.remove();
  sheet.clear();

  sheet
    .getRange(1, 1, 1, cols)
    .setValues([def.columns.map((c) => c.header)])
    .setFontWeight('bold')
    .setFontColor('#ffffff')
    .setBackground(HEADER_COLOR)
    .setVerticalAlignment('middle');
  sheet.setRowHeight(1, 28);
  sheet.setFrozenRows(1);

  def.columns.forEach((c, i) => sheet.setColumnWidth(i + 1, Math.round(c.width * 7.5)));

  if (rows.length > 0) {
    // Format teks dipasang sebelum menulis agar No. HP & NIM tidak kehilangan nol di depan
    def.columns.forEach((c, i) => {
      sheet.getRange(2, i + 1, rows.length, 1).setNumberFormat(c.type === 'number' ? '0' : '@');
    });
    sheet.getRange(2, 1, rows.length, cols).setValues(rows);
    sheet.getRange(1, 1, rows.length + 1, cols).createFilter();
  }

  // Buang baris kosong sisa data lama yang lebih panjang
  const extra = sheet.getMaxRows() - (rows.length + 1) - 50;
  if (extra > 0) sheet.deleteRows(rows.length + 52, extra);
}
