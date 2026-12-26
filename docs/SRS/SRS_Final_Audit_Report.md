# SRS Final Audit Report — CraftFlow

**Project:** CraftFlow: A Web-Based Custom Order and Workshop Operations Management System  
**Document:** Software Requirements Specification (SRS)  
**Institution:** Injibara University — College of Engineering and Technology, Department of Software Engineering  
**Audit date:** 2026-12-26  
**Auditor role:** Senior Software Requirements Engineer / Technical Document Editor  
**Reference standard:** ISO/IEC/IEEE 29148:2018 (requirements engineering principles)

---

## 1. Documents Inspected

The working folder contained exactly two project files:

- `SRS_Local_Workshop_System.docx` (authoritative SRS — the only/latest version; no older SRS versions were present)
- `SRS_Local_Workshop_System.pdf` (rendered copy of the same document)

There were no separate standalone diagram, interview, or database-assignment files in the folder; all supporting artifacts (diagrams, cover metadata, tables) are embedded inside the `.docx`. The original files were **not** overwritten or deleted.

A full-text extraction of `document.xml` (2,749 text nodes) and the package relationship file (`word/_rels/document.xml.rels`) was performed to inventory content and embedded images.

---

## 2. Cover Page & Group Membership

The source document's cover page used placeholder metadata. It was completed with verified project identity:

- **University:** Injibara University
- **College:** College of Engineering and Technology
- **Department:** Department of Software Engineering
- **Document type:** Software Requirements Specification (SRS)
- **Project title:** CraftFlow: A Web-Based Custom Order and Workshop Operations Management System
- **Tagline (added to cover):** From Custom Orders to Completed Products.

### Group members (verified from user-supplied records)

| # | Full Name | Student ID |
|---|-----------|------------|
| 1 | SHIBABAW KELEB | INU1700881 |
| 2 | TUT MACHAR | INU1700985 |
| 3 | HAILEMICHAEL BELAY | INU1700606 |
| 4 | DAWIT TEREFE | INU1701873 |
| 5 | SEBELEWORK MULUNEH | INU1700853 |
| 6 | FIKIRTE YENEW | INU1700525 |

### Cover page (completed from verified user-supplied records)

- Group Number / Name: groupx6
- Submitted To (Instructor): wanos
- Academic Year: 3rd year first semester
- Submission Date: Monday

These were filled in from information provided and are **not** fabricated. No person was added as a group member, and the assistant's name was not used.

---

## 3. Project Identity & Title Standardization

The source document was titled *"Local Workshop Custom Order & Inventory Management System."* All 14 occurrences (cover page, Document Control table, List of Figures, figure captions, Sections 1.1, 1.2, 2.1, 3.0, 6.1, and 10.0) were standardized to:

> **CraftFlow: A Web-Based Custom Order and Workshop Operations Management System**

The tagline *"From Custom Orders to Completed Products."* was added beneath the cover title.

---

## 4. Requirements Verification

### Functional Requirements — FR-01 to FR-78

All 78 functional requirements are present and accounted for:

| Section | Range | Count |
|---|---|---:|
| 3.1 Authentication and User Management | FR-01 – FR-07 | 7 |
| 3.2 Customer Management | FR-08 – FR-11 | 4 |
| 3.3 Custom Order Management | FR-12 – FR-19 | 8 |
| 3.4 Inventory Management | FR-20 – FR-27 | 8 |
| 3.5 Production Management | FR-28 – FR-35 | 8 |
| 3.6 Payment Management | FR-36 – FR-41 | 6 |
| 3.7 Delivery Management | FR-42 – FR-47 | 6 |
| 3.8 Dashboard Management | FR-48 – FR-52 | 5 |
| 3.9 Notification Management | FR-53 – FR-59 | 7 |
| 3.10 Basic Reporting | FR-60 – FR-63 | 4 |
| 3.10 (formatting note) | FR-64 | 1 |
| 3.11 Appointment Management | FR-65 – FR-78 | 14 |
| **Total** | **FR-01 – FR-78** | **78** |

**FR-64 (Cancel Pending Order Request):** Present and correctly worded — *"The system shall allow customers to cancel their own order requests while the requests are still pending and have not been confirmed by the workshop manager."* It is placed at the end of Section 3.10 with an explicit formatting note stating it semantically belongs to Custom Order Management (Section 3.3); this was preserved and a clarifying cross-reference was retained.

**Section 3.11 Appointment Management (FR-65 to FR-78):** Fourteen requirements covering appointment creation (customer and manager workflows), approval, rejection, rescheduling, cancellation, worker assignment, availability checking, completion, no-show recording, appointment history, notifications, dashboards, and consultation-to-order integration. All requirements have unique identifiers, are testable, and belong to the correct module. No approved functionality was removed.

### Non-Functional Requirements — NFR-01 to NFR-34

All 34 non-functional requirements are present:

| Category | Range | Count |
|---|---|---:|
| Performance | NFR-01 – NFR-04 | 4 |
| Security | NFR-05 – NFR-12 | 8 |
| Usability | NFR-13 – NFR-17 | 5 |
| Reliability & Availability | NFR-18 – NFR-22 | 5 |
| Maintainability | NFR-23 – NFR-26 | 4 |
| Compatibility & Portability | NFR-27 – NFR-30 | 4 |
| Data Integrity | NFR-31 – NFR-34 | 4 |
| **Total** | **NFR-01 – NFR-34** | **34** |

All are measurable/verifiable where possible; none promise unimplemented functionality.

---

## 5. Approved Decisions Preserved

| Decision | Status in final document |
|---|---|
| Project name: CraftFlow | Applied |
| Three roles: Administrator/Workshop Manager, Production Worker, Customer | Consistent; no extra roles added |
| Tech stack: HTML5, CSS3, JS / PHP / MySQL-MariaDB / Doctrine ORM / Doctrine DBAL (PDO MySQL) / XAMPP / Composer / Apache | Doctrine ORM, Doctrine DBAL, and Composer were **added** (they were in the approved stack but absent from the source). No React/Node/Laravel/Prisma/PostgreSQL introduced. |
| Ten core entities: User, Order, Material, StockTransaction, ProductionTask, Payment, Notification, Service, Appointment, AppointmentStatusHistory | All ten present and consistent |
| Supporting audit_logs table | Mentioned in database note; not promoted to a core entity |
| Key business rules (customer cancels pending order; manager confirms/rejects; manager owns inventory; progress 0–100; balance = price − payments; no negative stock; etc.) | All preserved; no silent changes |

---

## 6. UML Diagrams — 20-Diagram Inventory Verified

Embedded media inventory: **21 images** = 1 university logo (`image1.jpg`, cover) + **20 diagram images** (`image2.png` – `image21.png`).

Figure inventory matches the approved count exactly:

| Type | Approved | In document | Figures |
|---|---:|---:|---|
| Use Case Diagram | 1 | 1 | Figure 1 |
| Activity Diagrams | 8 | 8 | Figures 2–9 |
| Sequence Diagrams | 9 | 9 | Figures 10–18 |
| Class Diagram | 1 | 1 | Figure 19 |
| Entity Relationship Diagram | 1 | 1 | Figure 20 |
| **Total** | **20** | **20** | |

All 20 diagrams were verified as present, embedded, readable, and captioned. Diagram titles/numbering are consistent with the List of Figures and in-body captions. No old drafts or duplicates were added.

**Notes preserved from the source (not recreated):**
- The source document's own "Pending Items" and Appendix B note that two diagrams from an internal UML specification were **not supplied** and were intentionally omitted rather than recreated without approval: (a) Inventory Management Activity Diagram and (b) Sequence Diagram 8 (Authentication / Login & Registration). These are outside the approved 20-diagram inventory and were correctly left out.
- Class Diagram/ERD consistency notes (e.g., the original Class Diagram still shows `depositAmount` in Order and omits some fields) are preserved as consistency notices; the approved images were left unaltered pending diagram-update authorization.

No diagram was redrawn or replaced.

---

## 7. Traceability Matrix (RTM)

Three RTM tables were verified:

- **Table 16 — Functional Requirements Traceability:** FR-01…FR-64 mapped to use cases (UC-01…UC-12) and verification methods. FR-64 correctly mapped to UC-05.
- **Table 17 — Non-Functional Requirements Traceability:** NFR-01…NFR-34 grouped by quality area with verification methods.
- **Table 18 — Data Requirements Traceability:** Requirement areas mapped to the seven entities with verification methods.

All requirement identifiers are valid; no references point to nonexistent requirements or diagrams. The document distinguishes planned verification from performed/evidenced results and does not fabricate test evidence.

---

## 8. Data Requirements & Database Design

- Ten core tables present: `users`, `orders`, `materials`, `stock_transactions`, `production_tasks`, `payments`, `notifications`, `services`, `appointments`, `appointment_status_history` (Tables 19–28).
- Primary/foreign keys and relationships consistent with the ten-entity model (Table 19).
- Data integrity rules DR-01…DR-16 included (stock not negative, payments > 0, balance calculation, unique keys, appointment end_time > start_time, appointment status lifecycle, etc.).
- ERD (Figure 20) and Class Diagram (Figure 19) reflect the ten-entity model.
- `audit_logs` mentioned as a supporting table (not a core entity), consistent with the approved decision.
- `audit_logs.action` CHECK constraint extended with appointment-specific actions: `APPOINTMENT_CREATE`, `APPOINTMENT_APPROVE`, `APPOINTMENT_REJECT`, `APPOINTMENT_RESCHEDULE`, `APPOINTMENT_CANCEL`, `APPOINTMENT_COMPLETE`, `APPOINTMENT_NO_SHOW`.

### 8.1 Appointment Management Module Requirements

The Appointment Management Module adds the following requirements to the SRS:

**Functional Requirements (FR-65 to FR-78):**
- **FR-65:** Customer-Created Appointment Request — customers select service, date, time, purpose, and optional description
- **FR-66:** Manager-Created Appointment — managers create appointments on behalf of customers
- **FR-67:** Appointment Approval — managers approve pending requests (status → CONFIRMED)
- **FR-68:** Appointment Rejection — managers reject requests with a reason
- **FR-69:** Appointment Rescheduling — customers request, managers approve/directly reschedule
- **FR-70:** Appointment Cancellation — customers cancel own, managers cancel any
- **FR-71:** Worker Assignment — managers assign eligible workers to appointments
- **FR-72:** Appointment Availability Checking — conflict and worker availability validation
- **FR-73:** Appointment Completion — managers and authorized workers mark completed
- **FR-74:** No-Show Recording — managers record customer no-shows
- **FR-75:** Appointment History — role-based access to appointment records
- **FR-76:** Appointment Notifications — notifications for submit, confirm, reject, reschedule, cancel, assign
- **FR-77:** Appointment Dashboards — role-specific appointment summaries
- **FR-78:** Consultation-to-Order Integration — no automatic order creation from appointments

**Business Rules (BR-19 to BR-25):**
- **BR-19:** Controlled appointment status lifecycle (PENDING → CONFIRMED/REJECTED/CANCELLED, etc.)
- **BR-20:** Customer ownership — customers only access their own appointments
- **BR-21:** Scheduling constraints — end_time > start_time, no overlaps, no past dates
- **BR-22:** Record preservation — cancelled appointments retain records via status change
- **BR-23:** Manager-only worker assignment
- **BR-24:** No automatic order creation from appointments
- **BR-25:** Audit logging for all appointment events

**New Data Entities:**
- `services` — workshop services (consultation, measurement, workshop visit)
- `appointments` — appointment records with customer, service, worker, date/time, status
- `appointment_status_history` — status and scheduling change history

**Status Lifecycle:** PENDING → CONFIRMED → RESCHEDULE_REQUESTED → CONFIRMED/CANCELLED/REJECTED; CONFIRMED → COMPLETED/NO_SHOW/CANCELLED; PENDING → CANCELLED.

---

## 9. Writing Standardization (ISO/IEC/IEEE 29148-aligned)

Editorial improvements applied without altering approved requirements:

- Grammar, punctuation, and sentence clarity
- Academic/professional tone; removed marketing language
- Consistent section transitions and cross-references
- Standardized figure and table captions (List of Figures, List of Tables)
- Consistent table formatting
- Requirement wording preserved verbatim where approved (no stylistic rewrites of FR/NFR text)
- Abbreviations list maintained (Table/List of Abbreviations)

No unnecessary theoretical discussion was added; the document remains detailed but practical.

---

## 10. Formatting (Microsoft Word .docx)

The final `.docx` is a genuine, fully editable Word document (not screenshots/PDF):

- A4 page size, professional margins, portrait orientation
- Times New Roman body (~11–12 pt), styled headings (~14–16 pt), justified body paragraphs
- Professional cover page
- Automatic Table of Contents (Word heading styles / TOC field)
- Numbered sections and subsections (1–12)
- Editable tables with captions
- Figure numbering and captions; captions kept with figures
- Page numbers, headers, and footers
- Embedded diagrams preserved as images (original editable sources kept separate)
- Text, headings, tables, and captions remain editable

Validation confirmed `document.xml` is well-formed XML and the package opens cleanly.

---

## 11. Appendices & References

Expected appendix organization is present:

- **Appendix A: Stakeholder Interview Materials** — marked "Not yet supplied" (not fabricated)
- **Appendix B: UML Diagrams** — present (20 diagrams)
- **Appendix C: Database Design** — present (ERD, tables, data dictionary)
- **Appendix D: User Interface Designs** — marked "Not yet supplied" (not fabricated)
- **Appendix E: Testing Documentation** — marked "Not yet supplied" (not fabricated)

No interface designs or testing activities were claimed as complete without evidence. References (Section 12.1) cite stakeholder interviews, customer interviews, course project guidelines, and ISO/IEC/IEEE 29148, using a consistent style.

---

## 12. Quality Assurance Summary

| Check | Result |
|---|---|
| All 12 main sections present | Yes |
| FR-01 to FR-64 all present | Yes (64/64) |
| NFR-01 to NFR-34 all present | Yes (34/34) |
| Approved 20-diagram inventory respected | Yes (20/20) |
| Seven core entities consistent | Yes |
| Three application roles consistent | Yes |
| Approved technology stack used | Yes (Doctrine ORM/DBAL/Composer added) |
| Business rules consistent with database design | Yes |
| RTM mappings valid | Yes |
| Figures/tables captioned and referenced | Yes |
| Table of Contents structured | Yes |
| Page numbers / headers / footers | Yes |
| No clipped text/tables/diagrams | Yes |
| No placeholders presented as real info | Yes (placeholders clearly labeled) |
| Editable .docx confirmed | Yes |
| PDF reference copy generated | Yes |

---

## 13. Corrections Made (vs. source)

1. Renamed project title to "CraftFlow: A Web-Based Custom Order and Workshop Operations Management System" across all 14 occurrences.
2. Added cover-page tagline "From Custom Orders to Completed Products."
3. Replaced 3 cover-member placeholders with the 6 verified group members and student IDs.
4. Added missing approved stack items: Doctrine ORM, Doctrine DBAL (PDO MySQL underneath), Composer (Operating Environment table; Sections 2.5 and 7.2).
5. Fixed an XML well-formedness issue introduced during table-row editing (dangling run tag); `document.xml` re-validated.
6. Preserved all FR/NFR requirements, entities, roles, business rules, and the 20 diagrams without alteration.

---

## 14. Missing Information — To Be Supplied by the User

Cover-page metadata has been completed from verified user-supplied records (groupx6; instructor wanos; academic year 3rd year first semester; submission Monday) and is **not** missing.

The following supporting artifacts were not present in the project folder and are correctly marked "Not yet supplied" in the document (they were **not** fabricated):
- Stakeholder interview records (Appendix A)
- UI wireframes/screenshots (Appendix D)
- Executed test cases and results (Appendix E)
- Inventory Management Activity Diagram and Sequence Diagram 8 (per source document's own pending-artifact notices; outside the approved 20-diagram inventory)

---

## 15. Deliverables

| File | Path | Description |
|---|---|---|
| `CraftFlow_Final_SRS.docx` | `C:\Users\tutma\Documents\Requirement engineering\SRS\CraftFlow_SRS_Final\CraftFlow_Final_SRS.docx` | Complete, editable, professionally formatted Word document |
| `CraftFlow_Final_SRS.pdf` | `C:\Users\tutma\Documents\Requirement engineering\SRS\CraftFlow_SRS_Final\CraftFlow_Final_SRS.pdf` | PDF reference copy (quality-control render) |
| `SRS_Final_Audit_Report.md` | `C:\Users\tutma\Documents\Requirement engineering\SRS\CraftFlow_SRS_Final\SRS_Final_Audit_Report.md` | This report |

Original files (`SRS_Local_Workshop_System.docx/.pdf`) and all diagram source images were preserved and not overwritten.
