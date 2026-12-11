<?php
require_once __DIR__ . '/../includes/config.php';
requireLogin();

$pageTitle  = 'Aggregate Impact Value App Calibration';
$activePage = 'certificate';
include __DIR__ . '/../includes/header.php';

$db = getDB();
$stmt = $db->prepare("SELECT * FROM instrument_types WHERE slug = 'aggregate_impact' LIMIT 1");
$stmt->execute();
$instrument = $stmt->fetch();
$instrumentId = $instrument['id'] ?? null;
?>

<?php include __DIR__ . '/../includes/certificate_dock.php'; ?>
<div class="container">
    <h2 class="centered">AGGREGATE IMPACT VALUE APP CALIBRATION CERTIFICATE</h2>
    <form id="calibrationForm">
      <div class="title_input_pair">
        <label for="certificateNumber">Certificate No:</label>
        <input type="text" id="certificateNumber" required>
      </div>
      <div class="title_input_pair">
        <label for="serialNo">Serial No:</label>
        <div style="display: flex; flex-direction: column; gap: 4px; width: 100%;">
          <input type="text" id="serialNo" required>
          <div style="display: flex; align-items: center; gap: 6px; margin-top: 2px;">
            <input type="checkbox" id="useCertNoAsSerial" style="width: auto; margin: 0; cursor: pointer;" onchange="toggleCertNoAsSerial()" checked>
            <label for="useCertNoAsSerial" style="font-weight: normal; font-size: 12px; cursor: pointer; display: inline; margin: 0; user-select: none;">Use Certificate No. as Serial No.</label>
          </div>
        </div>
      </div>
      <div class="date">
        <div class="title_input_pair">
          <label for="calibrationDate">Date of Calibration:</label>
          <input type="date" id="calibrationDate" onchange="calculateNextDate()" required>
        </div>
        <div class="title_input_pair">
          <label for="nextCalibrationDate">Next Suggested Date:</label>
          <input type="date" id="nextCalibrationDate" required>
        </div>
      </div>
      <div class="title_input_pair">
        <label for="partyName">Company Name:</label>
        <input type="text" id="partyName" required>
      </div>
      <div class="title_input_pair">
        <label for="make">Make:</label>
        <input type="text" id="make" value="SHREEJI" required>
      </div>  
      <div class="title_input_pair">
        <label for="siteLocation">Site Location:</label>
        <input type="text" id="siteLocation" required>
      </div>

      <!-- IS 2386 (Part 4) Specifications Table Inputs -->
      <div style="margin-top: 20px; background: #f8fafc; padding: 15px; border-radius: 8px; border: 1px solid #e2e8f0;">
        <div style="display: flex; align-items: center; justify-content: space-between; flex-wrap: wrap; gap: 8px;">
          <div>
            <h4 style="margin:0; color: #1e293b;">Apparatus Calibration Specifications (IS 2386 Part 4 / IS 9377):</h4>
            <span style="font-size: 11px; color: #64748b; font-weight: 500;">Observed dimensions &amp; weights (editable when toggled ON)</span>
          </div>
          <div class="readings-toggle-controls">
            <input type="checkbox" id="useRandomReadings" hidden>
            <button type="button" id="btnToggleRandomReadings" class="readings-toggle-btn" aria-pressed="false">
              <span class="readings-toggle-track"><span class="readings-toggle-thumb"></span></span>
              <span>🎲 Random Readings (Within Limit)</span>
            </button>
            <button type="button" id="btnRerollRandomReadings" class="readings-reroll-btn" style="display: none;">
              🎲 Re-roll
            </button>
          </div>
        </div>
        <div id="readingsFieldsContainer" style="display: none; grid-template-columns: repeat(auto-fit, minmax(220px, 1fr)); gap: 10px; margin-top: 12px;">
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="spec_hammer_wt">Hammer Weight (13.5–14.0 kg):</label>
            <input type="text" id="spec_hammer_wt" value="13.75 kg">
          </div>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="spec_drop_ht">Free Fall Height (380 ± 5 mm):</label>
            <input type="text" id="spec_drop_ht" value="380.0 mm">
          </div>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="spec_cup_dia">Test Cup Internal Dia (102 mm):</label>
            <input type="text" id="spec_cup_dia" value="102.0 mm">
          </div>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="spec_cup_depth">Test Cup Internal Depth (50 mm):</label>
            <input type="text" id="spec_cup_depth" value="50.0 mm">
          </div>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="spec_measure">Cylindrical Measure (75 × 50 mm):</label>
            <input type="text" id="spec_measure" value="75.0 × 50.0 mm">
          </div>
          <div class="title_input_pair" style="margin-bottom: 0;">
            <label for="spec_tamping_rod">Tamping Rod (10 × 230 mm):</label>
            <input type="text" id="spec_tamping_rod" value="10.0 × 230.0 mm">
          </div>
        </div>
      </div>

      <?php include __DIR__ . '/../includes/certificate_loader.php'; ?>
    </form>
  </div>
<script src="<?= APP_URL ?>/assets/js/general-v3.js?v=<?= filemtime(__DIR__ . '/../assets/js/general-v3.js') ?>"></script>
  <script>
    const INSTRUMENT_ID = <?= json_encode($instrumentId) ?>;
    window.INSTRUMENT_SLUG = 'aggregate_impact';
  </script>
  <script>
    window.stickerPdfBlob = null;

    function setIdealAggregateImpactSpecs() {
      const defaults = {
        spec_hammer_wt: '13.75 kg',
        spec_drop_ht: '380.0 mm',
        spec_cup_dia: '102.0 mm',
        spec_cup_depth: '50.0 mm',
        spec_measure: '75.0 × 50.0 mm',
        spec_tamping_rod: '10.0 × 230.0 mm'
      };
      Object.entries(defaults).forEach(([id, val]) => {
        const el = document.getElementById(id);
        if (el) el.value = val;
      });
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    function generateRandomAggregateImpactSpecs() {
      const rand = (min, max, dec = 1) => (min + Math.random() * (max - min)).toFixed(dec);
      const updates = {
        spec_hammer_wt: `${rand(13.60, 13.90, 2)} kg`,
        spec_drop_ht: `${rand(377.0, 383.0, 1)} mm`,
        spec_cup_dia: `${rand(101.6, 102.4, 1)} mm`,
        spec_cup_depth: `${rand(49.6, 50.4, 1)} mm`,
        spec_measure: `${rand(74.7, 75.3, 1)} × ${rand(49.7, 50.3, 1)} mm`,
        spec_tamping_rod: `${rand(9.8, 10.2, 1)} × ${rand(229.0, 231.0, 1)} mm`
      };
      Object.entries(updates).forEach(([id, val]) => {
        const el = document.getElementById(id);
        if (el) el.value = val;
      });
      const form = document.getElementById('calibrationForm');
      if (form) form.dispatchEvent(new Event('input', { bubbles: true }));
    }

    document.addEventListener('DOMContentLoaded', function() {
      if (typeof setupReadingsToggle === 'function') {
        setupReadingsToggle({
          onIdeal: setIdealAggregateImpactSpecs,
          onRandom: generateRandomAggregateImpactSpecs,
          detectCustom: (fd) => {
            const defs = {
              spec_hammer_wt: '13.75 kg',
              spec_drop_ht: '380.0 mm',
              spec_cup_dia: '102.0 mm',
              spec_cup_depth: '50.0 mm',
              spec_measure: '75.0 × 50.0 mm',
              spec_tamping_rod: '10.0 × 230.0 mm'
            };
            return Object.entries(defs).some(([k, v]) => fd[k] && fd[k] !== v);
          }
        });
      }
    });

    window.getFormDetails = function() {
      const useCertCheck = document.getElementById("useCertNoAsSerial");
      const certNo = document.getElementById("certificateNumber") ? document.getElementById("certificateNumber").value : "";
      const serialNoVal = document.getElementById("serialNo") ? document.getElementById("serialNo").value : "";
      const getVal = (id, fb = "") => {
        const el = document.getElementById(id);
        return el && el.value.trim() ? el.value.trim() : fb;
      };
      return {
        certificateNumber: certNo,
        serialNo: (useCertCheck && useCertCheck.checked) ? certNo : serialNoVal,
        calibrationDate: getVal("calibrationDate").split("-").reverse().join("/"),
        siteLocation: getVal("siteLocation"),
        partyName: getVal("partyName"),
        make: getVal("make"),
        nextCalibrationDate: getVal("nextCalibrationDate").split("-").reverse().join("/"),
        spec_hammer_wt: getVal("spec_hammer_wt", "13.75 kg"),
        spec_drop_ht: getVal("spec_drop_ht", "380.0 mm"),
        spec_cup_dia: getVal("spec_cup_dia", "102.0 mm"),
        spec_cup_depth: getVal("spec_cup_depth", "50.0 mm"),
        spec_measure: getVal("spec_measure", "75.0 × 50.0 mm"),
        spec_tamping_rod: getVal("spec_tamping_rod", "10.0 × 230.0 mm")
      };
    }
    
    window.addCertificateDetails = function(doc, details) {
      doc.setTextColor(0, 0, 0);
      doc.setDrawColor(0, 0, 0);
      let Yalign = 46;
      doc.setFont("helvetica", "bold");
      doc.setFontSize(22);
      doc.text("CALIBRATION CERTIFICATE", doc.internal.pageSize.getWidth() / 2, Yalign, { align: 'center' });
      doc.setFont("helvetica", "normal");
      doc.setFontSize(10.5);
      doc.text(window.PDF_COMPANY_NAME + ": Calibration laboratory certifies that the instrument has been inspected,", 14, Yalign += 8);
      doc.text("tested, and calibrated in accordance with documented procedures using measuring and test", 14, Yalign += 5.5);
      doc.text("equipment traceable to international standards.", 14, Yalign += 5.5);

      doc.setFont("helvetica", "bold");
      doc.setFontSize(11);
      doc.text(`DATE : ${details.calibrationDate}`, 152, Yalign += 9);
      doc.text(`REF NO                         :     ${details.certificateNumber}`, 14, Yalign);

      const partyPrefix = "NAME OF PARTY         :     ";
      const partyPrefixWidth = doc.getTextWidth(partyPrefix);
      const partyLines = doc.splitTextToSize(details.partyName || "", 180 - partyPrefixWidth);
      Yalign += 8;
      doc.text(partyPrefix + (partyLines[0] || ""), 14, Yalign);
      for (let i = 1; i < partyLines.length; i++) {
        Yalign += 4.5;
        doc.text(partyLines[i], 14 + partyPrefixWidth, Yalign);
      }

      doc.text(`EQUIPMENT NAME      :     AGGREGATE IMPACT VALUE APP`, 14, Yalign += 8);
      doc.text(`SERIAL NO                   :     ${details.serialNo}`, 14, Yalign += 8);
      doc.text(`MAKE                            :     ${details.make} (AS PER IS 2386)`, 14, Yalign += 8);

      const siteLocPrefix = "SITE LOCATION          :     ";
      const prefixWidth = doc.getTextWidth(siteLocPrefix);
      const siteLocLines = doc.splitTextToSize(details.siteLocation || "", 180 - prefixWidth);
      Yalign += 8;
      doc.text(siteLocPrefix + (siteLocLines[0] || ""), 14, Yalign);
      for (let i = 1; i < siteLocLines.length; i++) {
        Yalign += 4.5;
        doc.text(siteLocLines[i], 14 + prefixWidth, Yalign);
      }
      doc.text(`NEXT DUE DATE         :     ${details.nextCalibrationDate}`, 14, Yalign += 8);

      // IS 2386 (Part 4) Apparatus Calibration Table
      Yalign += 7;
      doc.setFont("helvetica", "bold");
      doc.setFontSize(10);
      doc.text("SPECIFICATIONS & MEASURED VALUES (AS PER IS 2386 PART 4):", 14, Yalign);

      const specRows = [
        ["1", "Hammer (Tup) Weight", "13.5 – 14.0 kg", details.spec_hammer_wt || "13.75 kg", "OK"],
        ["2", "Free Fall Height", "380 ± 5 mm", details.spec_drop_ht || "380.0 mm", "OK"],
        ["3", "Test Cup Internal Dia", "102 mm", details.spec_cup_dia || "102.0 mm", "OK"],
        ["4", "Test Cup Internal Depth", "50 mm", details.spec_cup_depth || "50.0 mm", "OK"],
        ["5", "Cylindrical Measure (ID × Depth)", "75 mm × 50 mm", details.spec_measure || "75.0 × 50.0 mm", "OK"],
        ["6", "Tamping Rod (Dia × Length)", "10 mm × 230 mm", details.spec_tamping_rod || "10.0 × 230.0 mm", "OK"]
      ];

      doc.autoTable({
        head: [["SR.", "PARAMETER", "AS PER IS 2386 (PART 4)", "OBSERVED VALUE", "STATUS"]],
        body: specRows,
        startY: Yalign + 2.5,
        margin: { left: 14, right: 14 },
        theme: 'grid',
        styles: {
          fontSize: 8.5,
          cellPadding: 1.5,
          lineColor: [0, 0, 0],
          textColor: [0, 0, 0],
          lineWidth: 0.25,
          valign: 'middle'
        },
        headStyles: {
          fontSize: 8.5,
          fontStyle: 'bold',
          fillColor: [255, 255, 255],
          textColor: [0, 0, 0],
          lineColor: [0, 0, 0],
          lineWidth: 0.25,
          halign: 'center'
        },
        columnStyles: {
          0: { cellWidth: 12, halign: 'center' },
          1: { cellWidth: 62, halign: 'left' },
          2: { cellWidth: 46, halign: 'center' },
          3: { cellWidth: 42, halign: 'center' },
          4: { cellWidth: 20, halign: 'center' }
        }
      });

      const tableEndY = doc.lastAutoTable ? doc.lastAutoTable.finalY : (Yalign + 46);
      let footerY = Math.min(Math.max(tableEndY + 9, 194), 212);

      doc.setFont("helvetica", "bold");
      doc.setFontSize(10);
      doc.text(`CALIBRATED BY: YOGESH B JOSHI`, 14, footerY);

      doc.setFont("helvetica", "normal");
      doc.setFontSize(8.5);
      doc.text(`• REMARKS: This certificate is valid for 12 months from the date of calibration.`, 14, footerY += 5.5);
      doc.text(`• This certificate refers to the value obtained at the time of calibration.`, 14, footerY += 4.5);

      doc.setFont("helvetica", "bold");
      doc.setFontSize(10.5);
      doc.text("FOR, " + (window.PDF_COMPANY_NAME || "SHREEJI INSTRUMENTS"), 148, 232);
      doc.text("PROPRIETOR", 168, 254);
    }
    
    // --- Sticker logic ---
    async function generateInfoSticker() {
      const { jsPDF } = window.jspdf;
      const width = 60 * 2.83465;
      const height = 30 * 2.83465;
      const doc = new jsPDF({
        orientation: "landscape",
        unit: "pt",
        format: [width, height]
      });
      const details = getFormDetails();
      const primaryBlue = [19, 52, 165];
      const accentRed = [228, 34, 21];
      doc.setDrawColor(...primaryBlue);
      doc.setLineWidth(3);
      doc.rect(5, 5, width - 10, height - 10);
      const logoImg = new Image();
      logoImg.src = "../assets/images/logo.png";
      await new Promise(resolve => { logoImg.onload = resolve; logoImg.onerror = resolve; });
      if (logoImg.width) {
        doc.addImage(logoImg, "PNG", 8, 4, 12, 16);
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
      const rowHeight = 14;
      const labelWidth = tableWidth * 0.4;
      const tableData = [
        { label: "INST. ID NO.", value: details.certificateNumber || "N/A" },
        { label: "MAKE", value: details.make || "N/A" },
        { label: "CALIB. DATE", value: details.calibrationDate || "N/A" },
        { label: "NEXT DATE", value: details.nextCalibrationDate || "N/A" },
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
      dockDownloadBtn.style.display = "block";
      frame.scrollIntoView({ behavior: 'smooth' });
    }
    async function downloadSticker() {
      if (!window.stickerPdfBlob) {
        alert('Please generate the sticker first!');
        return;
      }
      const details = getFormDetails();
      const fileName = `InfoSticker_${details.certificateNumber || 'Unknown'}_${details.make || 'Unknown'}.pdf`;
      await savePDFWithLocation(window.stickerPdfBlob, fileName);
    }
  
    window.generateInfoSticker = generateInfoSticker;
    window.downloadSticker = downloadSticker;
</script>


<?php include __DIR__ . '/../includes/footer.php'; ?>