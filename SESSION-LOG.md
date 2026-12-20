# 📋 SESSION-LOG & HANDOVER (สมุดบันทึกการส่งต่องานระหว่าง Session / อุปกรณ์)

> **สำหรับ AI Agent ทุกตัว และผู้พัฒนา:**  
> ไฟล์นี้คือ **สมุดส่งเวรกลาง (Live Handover Log)** เพื่อให้การทำงานต่อเนื่องข้ามอุปกรณ์ (โน้ตบุ๊ก 💻 / มือถือ 📱) และข้าม Session AI (Antigravity, Claude, ChatGPT, Cursor ฯลฯ) ไม่ขาดตอนและไม่เกิดปัญหาโค้ดชนกัน

---

## ⚡ ขั้นตอนปฏิบัติเมื่อเปิด Session ใหม่ (Start Protocol)
เมื่อคุณ (AI) เริ่มต้น Session ใหม่บนเครื่องใดก็ตาม ให้ทำตามลำดับนี้ทันที:
1. **รันคำสั่งตรวจสอบและซิงค์โค้ดล่าสุด:**
   ```bash
   git status
   git pull --rebase origin master
   ```
2. **อ่าน `AI-RULES.md`** เพื่อเข้าใจสถาปัตยกรรม บัญชีทดสอบ และกฎเหล็ก (เช่น ห้ามสร้าง `runtime.php` บน localhost)
3. **อ่านตารางประวัติและงานคงค้างด้านล่างนี้** เพื่อทราบสถานะล่าสุดและสิ่งที่จะทำต่อ

---

## 🏁 ขั้นตอนปฏิบัติเมื่อปิด Session (End Protocol)
เมื่อทำงานเสร็จสิ้นหรือก่อนปิด Session:
1. **ทดสอบโค้ด:** รัน Linting (เช่น `php -l ...` และ `node -c ...`)
2. **อัปเดตไฟล์นี้ (`SESSION-LOG.md`):** บันทึกรายการที่ทำเสร็จ และระบุงานที่ต้องทำต่อ (Next Tasks)
3. **Commit และ Push ขึ้น GitHub เสมอ:**
   ```bash
   git add .
   git commit -m "..."
   git push origin master
   ```

---

## 📅 บันทึกประวัติการทำงาน (Session History)

### 📌 Session: 20 ธันวาคม 2569 (Committed & Pushed)
* **ผู้ปฏิบัติงาน:** Antigravity AI
* **รายการงานที่ทำเสร็จแล้ว:**
  1. **ฟังก์ชันใหม่: ระบบสแกน/ถ่ายรูปเอกสารที่ลงนามแล้ว (Mobile-Camera First)**
     * เพิ่ม `database/migrate_v5_signed_documents.php` และอัปเดต `database/schema.sql` ขยายตาราง `request_documents` (`page_no`, `original_name`, `mime_type`, `file_size`, `uploaded_by`, `verified_by`, `verified_at`, index `idx_req_docs_type`)
     * เพิ่ม `storage/documents/.htaccess` (`Require all denied`) + `.gitkeep` และเพิ่ม exclude `**/uploads/**`, `**/storage/**` ใน `.github/workflows/deploy.yml`
     * สร้าง `api/documents.php` (`list`, `archive`, `upload`, `file`, `update`, `delete`) — `committee` และ `president` จัดการได้ตลอดทุกสถานะคำขอ, `member` ดู/ดาวน์โหลด/พิมพ์เฉพาะคำขอตัวเอง (Read-only), ตรวจ MIME ด้วย `finfo`, จำกัด <= 5 MB/ไฟล์, สุ่มชื่อไฟล์, Authenticated Proxy กัน Path Traversal + `X-Content-Type-Options: nosniff`, บันทึก `audit_logs`
     * อัปเดต `api/requests.php` เพิ่ม `doc_count`, `has_signed_contract` ใน `list` และ metadata เอกสารใน `detail`
     * อัปเดต `assets/js/main.js` + `assets/css/style.css` เพิ่ม Modal ถ่ายรูปจากกล้องมือถือ (`capture="environment"`), Canvas Scan Enhancer (หมุน 90°, โหมดขาว-ดำคมชัด, จัดลำดับหน้า, บีบอัด <= 1600px JPEG 0.80), ตัวเลือกไฟล์อัลบั้ม/PDF, Viewer Modal, พิมพ์รวมชุดเอกสาร, ปุ่ม/badge ใน `requests`, `committeeRequest`, `approvals`, `presidentRequest`, `myRequests`, `requestDetail`, และแท็บใหม่ **คลังเอกสารสัญญา** ใน `reports`
  2. **แก้ของเดิม #1:** เพิ่มช่องให้ผู้กู้ (สมาชิก) เซ็นต์กำกับเอกสาร **1 ช่อง** ท้ายหน้าแรกของแบบ `กทบ.๐๔` (`ktb04p1` ใน `assets/js/main.js`) โดยคงรูปแบบและ `.marginal-sign` เดิมไว้ทั้งหมด
  3. **แก้ของเดิม #2:** แก้ชื่อประธานกองทุนในแบบฟอร์มไม่ให้ขึ้น `"ผู้ดูแลระบบ"` และไม่ซ้ำ `"(ประธานกองทุน)"` — อัปเดต `database/seed_admin.php`, `database/seed_mock_data.php`, `database/migrate_v5_signed_documents.php` (อัปเดต `admin` เป็น `นายสมเกียรติ ยางตาล`), และ `api/reports.php` (ดึงจาก `requests.president_by` ก่อน กรอง `'ผู้ดูแลระบบ'` และตัดวงเล็บตำแหน่งซ้ำ)
  4. **แก้ของเดิม #3:** เพิ่มสิทธิ์ให้ประธาน (`president`) ประกาศลง LINE ได้ด้วย — อัปเดต `api/line_notify.php` เป็น `require_role(['committee', 'president'])`, เพิ่มเมนู `ประกาศ LINE` ให้ประธานใน `renderShell()` และ route guard ใน `nav()`
  5. อัปเดต Cache-Buster ใน `index.php` เป็น `style.css?v=20261220-1` และ `main.js?v=20261220-1`
  6. ผ่านการตรวจสอบ Syntax: PHP 8 files (`php -l`) และ `node -c assets/js/main.js` ไม่มี error
* **งานที่ต้องทำต่อหลังเปิด XAMPP / บน Production:**
  1. รัน `database/migrate_v5_signed_documents.php` บน Localhost และอัปเดตโครงสร้างตาราง `request_documents` + ชื่อบัญชี `admin` บน Production (InfinityFree)
  2. ทดสอบใช้งานจริงบน Localhost (`http://localhost:3000`) และมือถือ (`375px`) แล้วจึง Commit/Push ตามคำสั่งผู้ใช้

### 📌 Session: 11 ธันวาคม 2569 (ต่อเนื่อง — Devin)
* **ผู้ปฏิบัติงาน:** Devin
* **รายการงานที่ทำเสร็จแล้ว:**
  1. แก้บั๊กเอกสารสัญญา กทบ.๐๔: ลบบรรทัด placeholder `๕. การกู้...` ที่ติดท้ายหน้า ๑ ของสัญญากู้ยืมเงินใน `assets/js/main.js` (generateFormHtml → ktb04p1) — ข้อ ๕ ฉบับเต็มอยู่หน้า ๒ อยู่แล้ว ทำให้ PDF พิมพ์ออกมาดูเหมือนค้าง/ไม่สมบูรณ์
  2. ผ่าน `node -c assets/js/main.js`

### 📌 Session: 11 ธันวาคม 2569 (Local Commit)
* **ผู้ปฏิบัติงาน:** Antigravity AI
* **อุปกรณ์ / สภาพแวดล้อม:** Termux / Linux
* **รายการงานที่ทำเสร็จแล้ว:**
  1. ซิงค์โค้ดล่าสุดจาก GitHub `origin/master` (`a6e391b`).
  2. แยกขั้นตอนการยื่นคำขอ (`new_request`) ใน `assets/js/main.js` และ `assets/css/style.css` เป็น 5 ขั้นตอน:
     * `1. เลือกสินค้า` — กรองหมวดหมู่, ปรับจำนวน, แถบสรุปยอดแบบ Real-time
     * `2. รายการที่เลือก` — แสดงรายการและยอดรวมแยกจากฟอร์มกรอกข้อมูล พร้อมตรวจเกณฑ์ 10,000–65,000 บาท
     * `3. กรอกข้อมูล` — ฟอร์มวัตถุประสงค์ (พร้อมปุ่มเติมคำ), ผู้ค้ำประกัน 1–3 คน, Checklist เอกสาร กทบ.
     * `4. สรุปทั้งหมด` — ทวนข้อมูลผู้กู้, ผู้ค้ำ, เอกสาร และรายการสินค้าก่อนยืนยันส่ง
     * `5. พิมพ์เอกสาร` — หน้าหลังส่งคำขอสำเร็จ พร้อมปุ่มพิมพ์แบบคำขอกู้ยืม (กทบ.๐๑/๐๒) และชุดสัญญาเพื่อลงลายมือชื่อทันที
  3. อัปเดต Cache-Buster ใน `index.php` เป็น `?v=20261211-1`.
  4. ผ่าน `node -c assets/js/main.js` และ `php -l index.php`.

---

### 📌 Session: 18 พฤศจิกายน 2569 (Commit: `14e082e`)
* **ผู้ปฏิบัติงาน:** Antigravity AI
* **อุปกรณ์ / สภาพแวดล้อม:** Windows (Localhost: 3000)
* **รายการงานที่ทำเสร็จแล้ว:**
  1. **การแสดงสถานภาพสมรสเป็นภาษาไทย:**
     * เพิ่มฟังก์ชัน `maritalText` แมปค่าสถานะจากฐานข้อมูล (`single` $\rightarrow$ โสด, `married` $\rightarrow$ สมรส, `widowed` $\rightarrow$ หม้าย, `divorced` $\rightarrow$ หย่าร้าง)
     * อัปเดตการแสดงผลในหน้าประวัติสมาชิกรายบุคคล (`renderMemberIndividual`), แบบฟอร์มพิมพ์ประวัติสมาชิก (`printOfficialIndividualMember`), และหน้าข้อมูลของฉัน (`profile`)
     * เพิ่ม Dropdown เลือกสถานภาพสมรสและช่องกรอกชื่อคู่สมรสในโมดอลสร้าง/แก้ไขสมาชิก (`showMemberForm` / `saveMember`)
  2. **ปุ่มเลือกทั้งหมดในหน้าสร้างรอบจัดซื้อ (Procurement Batch):**
     * เพิ่มปุ่ม "เลือกทั้งหมด" (`#btn-toggle-all-proc`) เหนือตารางคำขอที่อนุมัติแล้ว
     * เพิ่ม Checkbox ในหัวตาราง (`#proc-select-all`)
     * ซิงค์สถานะอัตโนมัติ: สลับเป็น "ยกเลิกการเลือก" เมื่อเลือกครบ และสลับกลับเมื่อยกเลิก
     * เพิ่มการตรวจสอบความถูกต้อง แจ้งเตือนเมื่อยังไม่ได้เลือกคำขออย่างน้อย 1 รายการ
  3. **แถบนำทางบนมือถือ (Mobile Sidebar Navigation):**
     * เพิ่มฉากหลังโปร่งแสง `#sidebar-backdrop` คลุมพื้นที่ว่างนอก Sidebar
     * สามารถกดที่พื้นที่ว่างภายนอกเพื่อปิดแถบนำทางได้ทันทีโดยคงอยู่หน้าเดิม ไม่ต้องรีเฟรชหรือกดเมนูซ้ำ
     * เพิ่มปุ่มปิดแถบนำทาง (`.sidebar-close-btn` ไอคอน `bi-x-lg`) บริเวณมุมขวาบนของหัวแถบ Sidebar
     * เพิ่ม Global Click Listener ดักจับการแตะนอกกรอบ Sidebar และรองรับปุ่ม `Escape`
  4. **การติดตั้งโปรแกรมและ Cache Busting:**
     * อัปเดต Cache-Buster ใน `index.php` เป็น `?v=20261118-2`
     * ผ่านการทดสอบ PHP 8.5 Linting และ JavaScript Syntax Check 100%

---

### 📌 Session: 16 พฤศจิกายน 2569 (Commit: `afec4ea`)
* **รายการงานที่ทำเสร็จแล้ว:**
  * ปรับแต่งธีม Dashboard ใหม่ (`dashboard-design.css`) แยกแดชบอร์ดสมาชิกและคณะกรรมการ/ประธาน

---

### 📌 Session: 15 พฤศจิกายน 2569 (Commit: `38ee6ed`, `13b1e1d`)
* **รายการงานที่ทำเสร็จแล้ว:**
  * ปรับปรุงระบบ Deploy InfinityFree ผ่าน GitHub Actions ให้คงไฟล์ `runtime.php` บน Production
  * เพิ่มระบบส่งประกาศแจ้งเตือนผ่าน LINE Group

---

## 🎯 งานคงค้างและสิ่งที่ต้องทำต่อ (Pending & Next Tasks)
1. **แบบฟอร์มเอกสารสัญญาทางการ (Official Contract Forms):**
   * ตรวจสอบความสมบูรณ์ของแบบพิมพ์ กทบ.๐๑–๐๕ ให้ตรงตามภาพต้นฉบับในโฟลเดอร์ `Doc/`
   * ตรวจสอบลายมือชื่อพยานและคณะกรรมการในแบบ กทบ.๐๔ และ กทบ.๐๕
2. **ระบบตรวจรับสินค้าและออกใบเสร็จ:**
   * ตรวจสอบขั้นตอนการตรวจรับสินค้าในรอบจัดซื้อ (`receiving_detail`) และการออกใบรับสินค้า/ใบเสร็จ
3. **การทดสอบบนอุปกรณ์จริง (Mobile & Desktop):**
   * ทดสอบการใช้งานบนมือถือผ่าน Production URL (`https://mspfasproject.lovestoblog.com`) เมื่อ Deploy เสร็จสิ้น

---

## 🔐 สรุปข้อมูลสำคัญในการเชื่อมต่อ
* **Repository:** `https://github.com/its-bormor/MSPFASProject.git` (Branch: `master`)
* **Local Web Server:** `http://localhost:3000` (PHP CLI: `D:\xampp\php\php.exe`)
* **Production URL:** `https://mspfasproject.lovestoblog.com`
* **Test Accounts:**
  * ประธานกองทุน: `admin` / `1111`
  * คณะกรรมการ: `comm01`, `comm02`, `comm03` / `123456`
  * สมาชิกทั่วไป: `M001` - `M050` / `123456`
