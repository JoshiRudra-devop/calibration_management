<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();

$pageTitle  = 'CTM Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'ctm' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<style>
  .READING-container {
    display: flex;
    flex-wrap: wrap;
    gap: 15px;
    width: 100%;
    margin-bottom: 20px;
  }
  .READING-container .title_input_pair {
    flex: 1 1 calc(50% - 15px);
    display: flex;
    flex-direction: column;
    margin-bottom: 0;
  }
  .READING-container label {
    font-weight: 600;
    margin-bottom: 5px;
    color: var(--text-mid);
    font-size: 0.9rem;
  }
  .READING-container input {
    width: 100%;
    padding: 10px;
    border: 1px solid var(--border);
    border-radius: 6px;
    font-size: 1rem;
  }
</style>
<div class="container">
    <h2 class="centered">CUBE TESTING MACHINE CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="form-group">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" required>
      </div>
      <div class="form-row">
        <div class="form-group">
            <label for="calibrationDate">Date of Calibration:</label>
            <input type="date" id="calibrationDate" onchange="calculateNextDate()" required>
        </div>
        <div class="form-group">
            <label for="nextCalibrationDate">Next Suggested Date:</label>
            <input type="date" id="nextCalibrationDate" required>
        </div>
      </div>
      <div class="form-group">
        <label for="partyName">Company Name:</label>
        <input type="text" id="partyName" required>
      </div>
      <div class="form-group">
        <label for="operated">Type of Machine:</label>
        <select id="operated">
          <option value="ELECTRICAL OPERATED">Electrical Operated</option>
          <option value="HAND OPERATED">HAND Operated</option>
        </select>
      </div>
      <div class="form-group">
        <label for="make">Make:</label>
        <input type="text" id="make" value="SHREEJI" required>
      </div>  
      <div class="form-group">
        <label for="serialNo">Serial No:</label>
        <input type="text" id="serialNo" required>
      </div>
      <div class="form-group">
        <label for="capacity">Capacity:</label>
        <select id="capacity">
          <option value="1000 KN">1000 KN</option>
          <option value="1200 KN">1200 KN</option>
          <option value="1500 KN">1500 KN</option>
          <option value="2000 KN">2000 KN</option>
        </select> 
      </div>
      <div class="form-group">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>
      <div class="form-group">
        <label for="ring">PROVIRING WANT TO SELECT:</label>
        <div style="display: flex; align-items: center; gap: 12px; flex-wrap: wrap;">
          <select id="ring" onchange="window.showInputBoxes()">
            <option value="">SELECT PROVIRING</option>
            <option value='1000KN'>1000 KN</option>
            <option value='2000KN'>2000 KN</option>
            <option value='2000KN new'>2000 KN NEW</option>
          </select>
          <div id="ctmModeSlider" style="display: inline-flex; background: #e2e8f0; border-radius: 8px; padding: 3px; gap: 3px;">
            <button type="button" id="ctmModeDefaultBtn" onclick="setCtmEntryMode('default')" style="border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; background: #0f766e; color: #fff;">Default (10 Values)</button>
            <button type="button" id="ctmModeManualBtn" onclick="setCtmEntryMode('manual')" style="border: none; padding: 6px 12px; border-radius: 6px; font-size: 12px; font-weight: 600; cursor: pointer; background: transparent; color: #334155;">Manual Entry (3 Cols)</button>
          </div>
        </div>
      </div>
      <div id="manualReadingContainer" style="display: none; margin: 12px 0; padding: 12px; background: #f8fafc; border: 1px solid #cbd5e1; border-radius: 8px;">
        <div style="font-weight: 700; color: #0f766e; margin-bottom: 8px; font-size: 13px;">Manual Entry (3 Sets + Auto Average)</div>
        <table style="width: 100%; border-collapse: collapse; font-size: 12px;">
          <thead>
            <tr style="background: #e2e8f0;">
              <th style="padding: 6px; border: 1px solid #cbd5e1;">Load (KN)</th>
              <th style="padding: 6px; border: 1px solid #cbd5e1;">1st Set (KN)</th>
              <th style="padding: 6px; border: 1px solid #cbd5e1;">2nd Set (KN)</th>
              <th style="padding: 6px; border: 1px solid #cbd5e1;">3rd Set (KN)</th>
              <th style="padding: 6px; border: 1px solid #cbd5e1;">Average (KN)</th>
            </tr>
          </thead>
          <tbody id="manualReadingBody"></tbody>
        </table>
      </div>
      <div class="READING-container">
            <div id="reading1000" class="READING-container" style="display: none;">
                <div class="title_input_pair">
                  <label for="i1">100</label>
                  <input type="text" id="i1" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i2">200</label>
                  <input type="text" id="i2" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i3">300</label>
                  <input type="text" id="i3" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i4">400</label>
                  <input type="text" id="i4" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i5">500</label>
                  <input type="text" id="i5" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i6">600</label>
                  <input type="text" id="i6" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i7">700</label>
                  <input type="text" id="i7" maxlength="7" >
                </div>  
                <div class="title_input_pair">
                  <label for="i8">800</label>
                  <input type="text" id="i8" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i9">900</label>
                  <input type="text" id="i9" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i10"> 1000</label>
                  <input type="text" id="i10" maxlength="7" >
                </div>
            </div>  
            <div id="reading2000" class="READING-container" style="display: none;">
                <div class="title_input_pair">
                  <label for="i21">200</label>
                  <input type="text" id="i21" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i22">400</label>
                  <input type="text" id="i22" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i23">600</label>
                  <input type="text" id="i23" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i24">800</label>
                  <input type="text" id="i24" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i25">1000</label>
                  <input type="text" id="i25" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i26">1200</label>
                  <input type="text" id="i26" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i27">1400</label>
                  <input type="text" id="i27" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i28">1600</label>
                  <input type="text" id="i28" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i29">1800</label>
                  <input type="text" id="i29" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i210"> 2000</label>
                  <input type="text" id="i210" maxlength="7" >
                </div>
            </div>
            <div id="reading2000new" class="READING-container" style="display: none;">
                <div class="title_input_pair">
                  <label for="i31">200</label>
                  <input type="text" id="i31" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i32">400</label>
                  <input type="text" id="i32" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i33">600</label>
                  <input type="text" id="i33" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i34">800</label>
                  <input type="text" id="i34" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i35">1000</label>
                  <input type="text" id="i35" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i36">1200</label>
                  <input type="text" id="i36" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i37">1400</label>
                  <input type="text" id="i37" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i38">1600</label>
                  <input type="text" id="i38" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i39">1800</label>
                  <input type="text" id="i39" maxlength="7" >
                </div>
                <div class="title_input_pair">
                  <label for="i310"> 2000</label>
                  <input type="text" id="i310" maxlength="7" >
                </div>
            </div>
      </div>
      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
    </form>
  </div>

  <script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script src="https://cdnjs.cloudflare.com/ajax/libs/jspdf/2.5.1/jspdf.umd.min.js"></script>
  <script>
    window.INSTRUMENT_SLUG = 'ctm';
    window.stickerPdfBlob = null;
    // NOTE: pdfSaved is already declared as a global `let` in general-v3.js —
    // redeclaring it here throws "Identifier 'pdfSaved' has already been declared",
    // which is a parse-time SyntaxError that silently kills this entire <script> block.

    window.ctmEntryMode = 'default';

    window.setCtmEntryMode = function(mode) {
      window.ctmEntryMode = (mode === 'manual') ? 'manual' : 'default';
      const defBtn = document.getElementById('ctmModeDefaultBtn');
      const manBtn = document.getElementById('ctmModeManualBtn');
      if (defBtn && manBtn) {
        if (window.ctmEntryMode === 'default') {
          defBtn.style.background = '#0f766e';
          defBtn.style.color = '#fff';
          manBtn.style.background = 'transparent';
          manBtn.style.color = '#334155';
        } else {
          manBtn.style.background = '#0f766e';
          manBtn.style.color = '#fff';
          defBtn.style.background = 'transparent';
          defBtn.style.color = '#334155';
        }
      }
      window.showInputBoxes();
    };

    window.updateManualRowAvg = function(rowIdx) {
      const v1 = parseFloat(document.getElementById(`m_s1_${rowIdx}`)?.value);
      const v2 = parseFloat(document.getElementById(`m_s2_${rowIdx}`)?.value);
      const v3 = parseFloat(document.getElementById(`m_s3_${rowIdx}`)?.value);
      const avgEl = document.getElementById(`m_avg_${rowIdx}`);
      if (!avgEl) return;
      const nums = [v1, v2, v3].filter(n => !isNaN(n));
      avgEl.textContent = nums.length === 3 ? ((v1 + v2 + v3) / 3).toFixed(2) : (nums.length > 0 ? (nums.reduce((a, b) => a + b, 0) / nums.length).toFixed(2) : '—');
    };

    window.renderManualGrid = function(option) {
      const tbody = document.getElementById('manualReadingBody');
      if (!tbody) return;
      const loads = (option === '1000KN')
        ? ["100", "200", "300", "400", "500", "600", "700", "800", "900", "1000"]
        : ["200", "400", "600", "800", "1000", "1200", "1400", "1600", "1800", "2000"];
      const existing = loads.map((_, idx) => ({
        s1: document.getElementById(`m_s1_${idx}`)?.value || '',
        s2: document.getElementById(`m_s2_${idx}`)?.value || '',
        s3: document.getElementById(`m_s3_${idx}`)?.value || ''
      }));
      tbody.innerHTML = loads.map((ld, idx) => `
        <tr>
          <td style="padding: 4px 6px; border: 1px solid #cbd5e1; font-weight: 600; text-align: center;">${ld}</td>
          <td style="padding: 4px; border: 1px solid #cbd5e1;"><input type="text" id="m_s1_${idx}" value="${existing[idx].s1}" oninput="updateManualRowAvg(${idx})" style="width: 100%; padding: 4px; box-sizing: border-box;"></td>
          <td style="padding: 4px; border: 1px solid #cbd5e1;"><input type="text" id="m_s2_${idx}" value="${existing[idx].s2}" oninput="updateManualRowAvg(${idx})" style="width: 100%; padding: 4px; box-sizing: border-box;"></td>
          <td style="padding: 4px; border: 1px solid #cbd5e1;"><input type="text" id="m_s3_${idx}" value="${existing[idx].s3}" oninput="updateManualRowAvg(${idx})" style="width: 100%; padding: 4px; box-sizing: border-box;"></td>
          <td id="m_avg_${idx}" style="padding: 4px 6px; border: 1px solid #cbd5e1; font-weight: 700; text-align: center; color: #0f766e;">—</td>
        </tr>
      `).join('');
      loads.forEach((_, idx) => updateManualRowAvg(idx));
    };

    window.showInputBoxes = function() {
      var ringSelect = document.getElementById("ring");
      if (!ringSelect) return;
      var option = ringSelect.value;
      var option1Inputs = document.getElementById("reading1000");
      var option2Inputs = document.getElementById("reading2000");
      var option3Inputs = document.getElementById("reading2000new");
      var manualContainer = document.getElementById("manualReadingContainer");
      
      if (option1Inputs) option1Inputs.style.display = "none";
      if (option2Inputs) option2Inputs.style.display = "none";
      if (option3Inputs) option3Inputs.style.display = "none";
      if (manualContainer) manualContainer.style.display = "none";
      
      if (!option) return;

      if (window.ctmEntryMode === 'manual') {
        window.renderManualGrid(option);
        if (manualContainer) manualContainer.style.display = "block";
      } else {
        if (option === "1000KN") {
            if (option1Inputs) option1Inputs.style.display = "flex";
        } else if (option === "2000KN") {
            if (option2Inputs) option2Inputs.style.display = "flex";
        } else if (option === "2000KN new") {
            if (option3Inputs) option3Inputs.style.display = "flex";
        }
      }
    };
    
    // Call once on load in case browser restored the dropdown value
    document.addEventListener('DOMContentLoaded', window.showInputBoxes);

    window.generateInfoSticker = async function() {
      const { jsPDF } = window.jspdf;
      const width = 60 * 2.83465;
      const height = 30 * 2.83465;
      const doc = new jsPDF({
        orientation: "landscape",
        unit: "pt",
        format: [width, height]
      });
      const certificateNumber = document.getElementById("certificateNumber").value;
      const capacity = document.getElementById("capacity").value;
      const calibrationDateRaw = document.getElementById("calibrationDate").value;
      const calibrationDate = calibrationDateRaw.split("-").reverse().join("/");
      const nextCalibrationDateRaw = document.getElementById("nextCalibrationDate").value;
      const nextCalibrationDate = nextCalibrationDateRaw.split("-").reverse().join("/");
      const serialNo = document.getElementById("serialNo").value;
      
      const primaryBlue = [19, 52, 165];
      const accentRed = [228, 34, 21];
      doc.setDrawColor(...primaryBlue);
      doc.setLineWidth(3);
      doc.rect(5, 5, width - 10, height - 10);
      
      const logoImg = new Image();
      logoImg.src = "../assets/images/logo.png";
      await new Promise(resolve => { logoImg.onload = resolve; logoImg.onerror = resolve; });
      if (logoImg.width) {
        doc.addImage(logoImg, "PNG", 20, 7, 7, 7);
      }
      doc.setFont("times", "bold");
      doc.setFontSize(8);
      doc.setTextColor(...accentRed);
      doc.text(window.PDF_COMPANY_NAME, 32, 13);
      doc.setFont("times", "normal");
      doc.setFontSize(4);
      doc.setTextColor(...primaryBlue);
      doc.text("SALES • SERVICE • REPAIRING • CALIBRATIONS", width / 2, 18, { align: "center" });
      
      const tableLeft = 15;
      const tableTop = 20;
      const tableWidth = width - 30;
      const rowHeight = 13;
      const labelWidth = tableWidth * 0.4;
      const tableData = [
        { label: "SERIAL NO.", value: serialNo || "N/A" },
        { label: "MODEL", value: capacity || "N/A" },
        { label: "CALIB. DATE", value: calibrationDate || "N/A" },
        { label: "NEXT DATE", value: nextCalibrationDate || "N/A" },
      ];
      
      doc.setDrawColor(0, 0, 0);
      doc.setLineWidth(1);
      doc.rect(tableLeft, tableTop, tableWidth, rowHeight * tableData.length);
      tableData.forEach((row, index) => {
        const rowY = tableTop + (index * rowHeight);
        if (index > 0) doc.line(tableLeft, rowY, tableLeft + tableWidth, rowY);
        doc.line(tableLeft + labelWidth, rowY, tableLeft + labelWidth, rowY + rowHeight);
        doc.setFillColor(255, 255, 255);
        doc.rect(tableLeft, rowY, labelWidth, rowHeight, 'F');
        const labelY = rowY + rowHeight / 2 + 1;
        const valueY = rowY + rowHeight / 2 + 1;
        doc.setFont("times", "bold");
        doc.setFontSize(4.5);
        doc.setTextColor(...primaryBlue);
        doc.text(row.label, tableLeft + 4, labelY, { baseline: 'middle' });
        doc.setFont("times", "normal");
        doc.setFontSize(4.5);
        doc.setTextColor(0, 0, 0);
        doc.text(row.value, tableLeft + labelWidth + 5, valueY, { baseline: 'middle' });
      });
      window.stickerPdfBlob = doc.output('blob');
      const pdfURL = URL.createObjectURL(stickerPdfBlob);
      const frame = document.getElementById("stickerPreviewFrame");
      frame.src = pdfURL;
      frame.style.display = "block";
      const dockDownloadBtn = document.querySelector('.side-dock #downloadStickerBtn');
      if (dockDownloadBtn) dockDownloadBtn.style.display = "block";
      frame.scrollIntoView({ behavior: 'smooth' });
    }

    window.downloadSticker = async function() {
      if (!window.stickerPdfBlob) {
        alert('Please generate the sticker first!');
        return;
      }
      const certificateNumber = document.getElementById("certificateNumber").value;
      await savePDFWithLocation(window.stickerPdfBlob, `CTM_Sticker_${certificateNumber}.pdf`);
    };

    window.getFormDetails = function() {
      const inputs1000 = [];
      for (let i = 1; i <= 10; i++) {
        const el = document.getElementById(`i${i}`);
        inputs1000.push(el ? el.value : '');
      }
      const inputs2000 = [];
      for (let i = 1; i <= 10; i++) {
        const el = document.getElementById(`i2${i}`);
        inputs2000.push(el ? el.value : '');
      }
      const inputs2000new = [];
      for (let i = 1; i <= 10; i++) {
        const el = document.getElementById(`i3${i}`);
        inputs2000new.push(el ? el.value : '');
      }
      const manualSets = { set1: [], set2: [], set3: [] };
      for (let idx = 0; idx < 10; idx++) {
        manualSets.set1.push(document.getElementById(`m_s1_${idx}`)?.value || '');
        manualSets.set2.push(document.getElementById(`m_s2_${idx}`)?.value || '');
        manualSets.set3.push(document.getElementById(`m_s3_${idx}`)?.value || '');
      }
      return {
        certificateNumber: document.getElementById("certificateNumber").value,
        calibrationDate: document.getElementById("calibrationDate").value.split("-").reverse().join("/"),
        siteLocation: document.getElementById("siteLocation").value,
        partyName: document.getElementById("partyName").value,
        operated: document.getElementById("operated").value,
        make: document.getElementById("make").value,
        ring: document.getElementById("ring").value,
        serialNo: document.getElementById("serialNo").value,
        capacity: document.getElementById("capacity").value,
        nextCalibrationDate: document.getElementById("nextCalibrationDate").value.split("-").reverse().join("/"),
        ctmEntryMode: window.ctmEntryMode || 'default',
        manualSets: manualSets,
        inputs1000: inputs1000,
        inputs2000: inputs2000,
        inputs2000new: inputs2000new,
        saveentry: `CTM_${document.getElementById("make").value}_${document.getElementById("serialNo").value || "Unknown"}`
      };
    };

    function getCtmCellText(details, defaultArr, rowIdx, colIdx) {
      if (details.ctmEntryMode === 'manual' && details.manualSets) {
        const s1 = details.manualSets.set1?.[rowIdx] || '';
        const s2 = details.manualSets.set2?.[rowIdx] || '';
        const s3 = details.manualSets.set3?.[rowIdx] || '';
        if (colIdx === 2) return s1;
        if (colIdx === 3) return s2;
        if (colIdx === 4) return s3;
        if (colIdx === 5) {
          const nums = [parseFloat(s1), parseFloat(s2), parseFloat(s3)].filter(n => !isNaN(n));
          return nums.length === 3 ? ((nums[0] + nums[1] + nums[2]) / 3).toFixed(2) : (nums.length > 0 ? (nums.reduce((a, b) => a + b, 0) / nums.length).toFixed(2) : '');
        }
      }
      return (defaultArr && defaultArr[rowIdx]) ? defaultArr[rowIdx] : '';
    }

    window.addCertificateDetails = function(doc, details) {
      details = details || {};
      doc.setFont("helvetica", "bold");
      doc.setFontSize(25);
      doc.text("CALIBRATION CERTIFICATE", doc.internal.pageSize.getWidth() / 2, 46, { align: "center" });
      doc.setFontSize(10);

      doc.setFont("helvetica", "bold");
      doc.setFontSize(11);
      let curY = 56;
      doc.text(`DATE:-${details.calibrationDate || ''}`, 160, curY);
      doc.text(`REF NO                       :-    ${details.certificateNumber || ''}`, 14, curY);

      curY += 9;
      const partyPrefix = "NAME OF PARTY       :-    ";
      const partyPrefixWidth = doc.getTextWidth(partyPrefix);
      const partyLines = doc.splitTextToSize(details.partyName || "", 180 - partyPrefixWidth);
      doc.text(partyPrefix + (partyLines[0] || ""), 14, curY);
      for (let i = 1; i < partyLines.length; i++) {
        curY += 4.5;
        doc.text(partyLines[i], 14 + partyPrefixWidth, curY);
      }

      curY += 9;
      doc.text(`EQUIPMENT NAME    :-    CUBE TESTING MACHINE ( ${details.operated || 'ELECTRICAL OPERATED'} )`, 14, curY);
      curY += 9;
      doc.text(`CAPACITY  / MAKE    :-    ${details.capacity || ''}  /  ${details.make || ''}`, 14, curY);
      curY += 9;
      doc.text(`SERIAL NO                  :-    ${details.serialNo || ''}`, 14, curY);
      doc.text(`NEXT DUE DATE:-${details.nextCalibrationDate || ''}`, 140, curY);

      curY += 9;
      const siteLocPrefix = "SITE LOCATION         :-    ";
      const siteLocPrefixWidth = doc.getTextWidth(siteLocPrefix);
      const siteLocLines = doc.splitTextToSize(details.siteLocation || "", 180 - siteLocPrefixWidth);
      doc.text(siteLocPrefix + (siteLocLines[0] || ""), 14, curY);
      for (let i = 1; i < siteLocLines.length; i++) {
        curY += 4.5;
        doc.text(siteLocLines[i], 14 + siteLocPrefixWidth, curY);
      } 

      doc.setFontSize(9.5);
      doc.setFont("helvetica", "bold");
      let RING = String(details.ring || "");
      if (!RING || RING === 'undefined' || RING === 'null' || RING === '') {
        RING = "1000KN";
      }

      curY += 9;
      if(RING === "1000KN"){
        doc.text(`CALIBRATION INSTRUMENT 1000KN`, 14, curY);  
        doc.text(`PROVING RING NO:1000KN 065 IS 4169:2014`, 14, curY + 5);  
        doc.text(`CALIBRATED BY : NATIONAL COUNCIL FOR CEMENT AND BUILDING MATERIALS`, 14, curY + 10);  
        doc.setFont("helvetica", "bold");
        doc.setFontSize(9.5);
        const startX = 13;
        const startY = 133;
        const cellWidth = 30;
        const cellHeight = 6.2;

        doc.text(`IN DIVISIONS`, 16, 132.5);
        doc.text(`KN`, 174, 132.5);

        const fixedTexts = ["DEFLECTION", "LOAD IN KN", "1st SET IN KN", "2nd SET IN KN", "3rd SET IN KN", "AVERAGE IN"];

        for (let k = 0; k < 6; k++) {
          const x = startX + k * cellWidth;
          doc.rect(x, 124, cellWidth, 9);
          doc.text(fixedTexts[k], x + 2, 129);
        }

        const fixedValuesColumn1 = ["79.1", "155.2", "232.3", "308.1", "384.4", "460.1","536.7", "613.4", "689.7", "766.1"];
        const fixedValuesColumn2 = ["100", "200", "300", "400", "500", "600", "700", "800", "900", "1000"];

        for (let i = 0; i < 10; i++) {
          for (let j = 0; j < 6; j++) {
            const x = startX + j * cellWidth;
            const y = startY + i * cellHeight;
            doc.rect(x, y, cellWidth, cellHeight);

            let textValue = "";
            if (j === 0) textValue = fixedValuesColumn1[i];
            else if (j === 1) textValue = fixedValuesColumn2[i];
            else textValue = getCtmCellText(details, details.inputs1000, i, j);

            const textWidth = doc.getTextWidth(textValue);
            const centeredX = x + (cellWidth - textWidth) / 2;
            doc.text(textValue, centeredX, y + 4.5);
          }
        }
      }
      else if(RING === "2000KN"){
        doc.text(`CALIBRATION INSTRUMENT 2000KN`, 14, 110);  
        doc.text(`PROVING RING NO:2000KN 094 IS 4169:2014`, 14, 115);  
        doc.text(`CALIBRATED BY : NATIONAL COUNCIL FOR CEMENT AND BUILDING MATERIALS`, 14, 120);  
        doc.setFont("helvetica", "bold");
        doc.setFontSize(9.5);
        const startX = 13;
        const startY = 133;
        const cellWidth = 30;
        const cellHeight = 6.2;

        doc.text(`IN DIVISIONS`, 16, 132.5);
        doc.text(`KN`, 174, 132.5);

        const fixedTexts = ["DEFLECTION", "LOAD IN KN", "1st SET IN KN", "2nd SET IN KN", "3rd SET IN KN", "AVERAGE IN"];

        for (let k = 0; k < 6; k++) {
          const x = startX + k * cellWidth;
          doc.rect(x, 124, cellWidth, 9);
          doc.text(fixedTexts[k], x + 2, 129);
        }

        const fixedValuesColumn1 = ["84.1", "168.6", "254.7", "342.1", "429.1", "513.9", "600.9", "689.2", "776.7", "865.8"];
        const fixedValuesColumn2 = ["200", "400", "600", "800", "1000", "1200", "1400", "1600", "1800", "2000"];

        for (let i = 0; i < 10; i++) {
          for (let j = 0; j < 6; j++) {
            const x = startX + j * cellWidth;
            const y = startY + i * cellHeight;
            doc.rect(x, y, cellWidth, cellHeight);

            let textValue = "";
            if (j === 0) textValue = fixedValuesColumn1[i];
            else if (j === 1) textValue = fixedValuesColumn2[i];
            else textValue = getCtmCellText(details, details.inputs2000, i, j);

            const textWidth = doc.getTextWidth(textValue);
            const centeredX = x + (cellWidth - textWidth) / 2;
            doc.text(textValue, centeredX, y + 4.5);
          }
        }
      }
      else if(RING === "2000KN new"){
        doc.text(`CALIBRATION INSTRUMENT 2000KN`, 14, 110);  
        doc.text(`PROVING RING NO:2000KN 381 IS 4169:2014`, 14, 115);  
        doc.text(`CALIBRATED BY : NATIONAL COUNCIL FOR CEMENT AND BUILDING MATERIALS`, 14, 120);  
        doc.setFont("helvetica", "bold");
        doc.setFontSize(9.5);
        const startX = 13;
        const startY = 133;
        const cellWidth = 30;
        const cellHeight = 6.2;

        doc.text(`IN DIVISIONS`, 16, 132.5);
        doc.text(`KN`, 174, 132.5);

        const fixedTexts = ["DEFLECTION", "LOAD IN KN", "1st SET IN KN", "2nd SET IN KN", "3rd SET IN KN", "AVERAGE IN"];

        for (let k = 0; k < 6; k++) {
          const x = startX + k * cellWidth;
          doc.rect(x, 124, cellWidth, 9);
          doc.text(fixedTexts[k], x + 2, 129);
        }

        const fixedValuesColumn1 = ["73.1","145.1","215.2","284.7","356.1","427.4","498.1","569.4","641.3","714.1"];
        const fixedValuesColumn2 = ["200", "400", "600", "800", "1000", "1200", "1400", "1600", "1800", "2000"];

        for (let i = 0; i < 10; i++) {
          for (let j = 0; j < 6; j++) {
            const x = startX + j * cellWidth;
            const y = startY + i * cellHeight;
            doc.rect(x, y, cellWidth, cellHeight);

            let textValue = "";
            if (j === 0) textValue = fixedValuesColumn1[i];
            else if (j === 1) textValue = fixedValuesColumn2[i];
            else textValue = getCtmCellText(details, details.inputs2000new, i, j);

            const textWidth = doc.getTextWidth(textValue);
            const centeredX = x + (cellWidth - textWidth) / 2;
            doc.text(textValue, centeredX, y + 4.5);
          }
        }
      }
      doc.setFont("helvetica", "bold");
      doc.setFontSize(11);
      doc.setFont("helvetica", "bold");
      doc.setFontSize(10);
      doc.text("CALIBRATED BY: YOGESH B JOSHI", 14, 206);
      doc.setFontSize(9);
      doc.text("• REMARKS: This certificate is valid for 12 months from the date of calibration.", 14, 212);
      doc.text("• This certificate refers to the value obtained at the time of calibration.", 14, 217);
      doc.setFont("helvetica", "bold");
      doc.setFontSize(10.5);
      doc.text("FOR, " + (window.PDF_COMPANY_NAME || "SHREEJI INSTRUMENTS"), 150, 236);
      doc.text("PROPRIETOR", 170, 254);
    }
  </script>

<?php include __DIR__ . '/../includes/footer.php'; ?>
