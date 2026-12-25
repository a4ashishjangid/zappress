/**
 * ZapPress -> Google Sheets receiver
 *
 * Paste this into Extensions > Apps Script in your Google Sheet, then deploy it
 * as a Web app (see the setup steps). Every POST from ZapPress adds one row.
 *
 * - The first row becomes the header row automatically.
 * - If you later add a new field in ZapPress, a new column is added for it.
 * - Only data that ZapPress sends is stored. Nothing is read back out.
 */

// Optional but recommended: a shared secret so strangers who find the URL cannot add rows.
// Apps Script cannot read HTTP headers, so ZapPress sends it inside the JSON body:
// add a line  "_key": "<this value>"  to the API step's body. Leave as '' to skip the check.
var SECRET = '';

var SHEET_NAME = 'Sheet1'; // the tab to write to

function doPost(e) {
  var lock = LockService.getScriptLock();
  lock.waitLock(20000);
  try {
    var data = JSON.parse(e.postData.contents);

    if (SECRET && data['_key'] !== SECRET) {
      return out({ ok: false, error: 'bad key' });
    }
    delete data['_key'];

    var sheet = SpreadsheetApp.getActive().getSheetByName(SHEET_NAME) || SpreadsheetApp.getActiveSheet();
    var lastCol = sheet.getLastColumn();
    var headers = lastCol ? sheet.getRange(1, 1, 1, lastCol).getValues()[0] : [];

    // Add a column for any field we have not seen before.
    Object.keys(data).forEach(function (k) {
      if (headers.indexOf(k) === -1) {
        headers.push(k);
        sheet.getRange(1, headers.length).setValue(k).setFontWeight('bold');
      }
    });

    var row = headers.map(function (h) {
      var v = data[h];
      if (v === undefined || v === null) return '';
      v = String(v);
      // Stop "=formulas" typed by visitors from running in the sheet.
      return /^[=+\-@]/.test(v) ? "'" + v : v;
    });
    sheet.appendRow(row);

    return out({ ok: true });
  } catch (err) {
    return out({ ok: false, error: String(err) });
  } finally {
    lock.releaseLock();
  }
}

function out(obj) {
  return ContentService.createTextOutput(JSON.stringify(obj)).setMimeType(ContentService.MimeType.JSON);
}
