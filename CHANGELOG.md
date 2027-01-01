# Changelog

Versions follow `MAJOR.MINOR.PATCH`. The number lives in the `VERSION` file and is shown by `php cli/doctor.php`.

## 1.87.1 - 2027-01-01

Polish of v1.85.0 - v1.87.0.

- **Jobs in Storage:** a job whose 1st available date is more than 30 days away (1st available basis) shows its "Moves to Ready on" date again, like the TBA hint.
- Checked in a real browser at 360 / 768 / 1280 px: a long email and second phone wrap with no sideways scrolling on Job Details, Add / Edit Job and the order slip; the slip still prints on 1 page (A4 and Letter). Spaces around the email and second phone are trimmed (new tests).

## 1.87.0 - 2027-01-01

Client: "Soaring Hawk Movers. I never put it as broker" (it is on the Carriers / Companies list, added 2026-12-24).

- **Broker box (Add / Edit Job):** the suggestions are now only the brokers already used on jobs. The Carriers / Companies list is no longer mixed in. A new broker can still be typed, and it is offered from then on.
- The Carrier box, the Carriers / Companies page and company invoices (matched to the job's broker by name) are unchanged. No data changes.
- Tests: a date-dependent check in tests/run.php now uses a fixed date (its test job had passed the 30 free storage days on the real calendar). phase36 and the browser walkthrough follow the new rule; 5 new checks in phase93.

## 1.86.0 - 2026-12-31

Client: "I need one more optional phone number box and another field email address."

- **Add / Edit Job:** new optional **Second phone number** and **Customer email** fields, right after the customer phone number. The email must be a valid address; the phone follows the same rule as the first phone.
- **Job Details:** the second phone is a tap-to-call link and the email a mail link; empty ones show no row.
- **Printed order slip:** the second phone sits next to the first phone, and an Email line appears when there is one.
- **Search** finds a job by its email or its second phone (whatever the punctuation).
- **Full export, import and the import template:** new last columns **Second Phone** and **Customer Email**. Older columns keep their places; the section exports keep the client's own sheet columns.
- Changes are recorded in the audit log like every other field.
- Migration 046 only adds two empty columns; no existing data changes. Tests: new phase93 (25 checks), phase5 column counts updated.

## 1.85.0 - 2026-12-29

Client: "in Jobs in storage only jobs TBA, and jobs available 1st delivery date more than 30 days"; "ready for delivery any jobs that 1st available date less than 30 days"; "future jobs needs to be in future jobs"; a passed 1st available date "should be ready for delivery". Applies when Settings -> Count the days from = 1st available date (the live setting). No data changes.

- **Future Jobs only:** a job not picked up yet (pickup date today or later) is no longer also listed in Ready for Delivery or More Than 30 Days.
- **Ready for Delivery:** picked-up jobs whose 1st available date is within 30 days, or has already passed (before: more than 30 days past moved to More Than 30 Days).
- **More Than 30 Days:** picked-up jobs whose 1st available date is more than 30 days away; they are also in Jobs in Storage.
- **Jobs in Storage:** only picked-up jobs with a 1st available date of TBA or more than 30 days away, plus picked-up jobs on hold (before: every picked-up job).
- The Pickup date basis is unchanged. Tests: phase3, phase7, phase8, phase10 and phase89 updated (8 new checks).

## 1.84.1 - Dashboard: Storage fees total counts jobs in Stage

- **Fix** (formula check): the dashboard's **Storage fees (on undelivered jobs)** card left out jobs in **Stage**, so it showed less than was really due whenever a Stage job owed storage. It now counts every job that is not delivered or cancelled (Booked, Stage, In Transit, On Hold), the same statuses the storage fee itself uses. No job data changes; only the total on the card.
- Formula check of the whole program (independent recalculation, 2,631 checks): Total to BH, Balance due, payments, Print Slip, storage fee (all modes and bases), carrier invoice CF Pay and totals, and the outstanding balance all matched; this card was the only difference.

## 1.84.0 - A carrier invoice made before its job fills in the job's carrier and driver

- **Fix** (client: "I already assigned carrier and driver, it does not assign automatically", job MU4735578): when a carrier invoice was saved **before** the job existed, the job was later linked to the invoice but did not get its Carrier and Driver, so Move to Stage asked for them again. Now a job gets the invoice's Carrier, Driver and driver phone as soon as it is **added, imported or renamed** to a job number on a carrier invoice. Same rule as before: only empty fields are filled, nothing is overwritten, voided invoices are ignored, and the job's history names the invoice.
- **One-time catch-up** for jobs linked before this version: `php cli/fill-carriers.php` lists them (changes nothing); `php cli/fill-carriers.php --apply` fills them in.

## 1.83.1 - Polish: Print Slip money adds up; slip follows the paper size

- **Print Slip money now follows the job's own rule** (Balance = Grand total - Deposit - Paid - Discount - Paid at delivery). Customer Payments now include **Paid at delivery** (deposit + paid + paid at delivery), and a **Discount** gets its own line when there is one, so Total - Payments - Discount always equals the Customer Move Balance. Before, a job with a discount or a payment at delivery showed lines that did not add up (the balance itself was always right).
- A job with no Grand total now shows Total For Services as Total to BH + Deposit instead of a dash, so the lines still add up.
- The slip, like the storage label, now prints on the paper chosen in the print window (Letter, Legal or A4).

## 1.83.0 - Storage label: content lower on the page, empty space at the top

- The storage label's logo, title and lines now stay together at the bottom of the sheet, so any spare paper is left empty at the **top** instead of the bottom (client: "put the logo a little bit lower, I want empty space on top").
- The label now follows the paper chosen in the print window (Letter, Legal or A4) instead of always being A4, so it fills a US Letter sheet properly.
- If the lines are very long, the logo area shrinks so everything still fits on one page.

## 1.82.0 - Storage label in the client's order

- Print Storage Label now lists the lines in the exact order of the client's sample: **Job Number, Customer Name, Moving To, Pick Up Date, Delivery Date, Sticker Color, Lot Number, Pads**. Sticker Color is the color and range ("White – 1-120"); Lot Number and Pads have lines of their own. An empty line stays blank to write on.
- Spacing tightened a little so all eight lines fit on one A4 page, even with the longest values.

## 1.81.2 - Fix: the Print button on the slip and the storage label

- The Print button on Print Slip and Print Storage Label did nothing, and the print window did not open by itself: their print page did not load the app script. It does now, so clicking **Print** (or the Print Slip / Print Storage Label button on the job page) opens the print window. No Ctrl+P needed.

## 1.81.1 - Print polish: nothing is cut off

- Print Slip: very long operation notes now continue on a second A4 sheet instead of being cut off at the bottom of the first. A normal slip still prints on one page.
- Storage label: two more font sizes for very long values (a full-length address, or lot / color / range at their longest), so the sheet always stays on one A4 page with everything readable.

## 1.81.0 - Print Slip (moving order slip); lot and color on the storage label

* **The client: "Print Slip", like the old program's Moving Order Slip.** Every job page has a **Print Slip** button. It prints one A4 page for the moving team:
  * "This slip printout is for the Moving Team." and, in red, **"Please call Customer 24 hours in Advance!!!"**
  * Status (Future / Storage / Stage / In Transit / Delivered ...), Reference, Job No., Customer Name, Date Customer Can Receive Delivery (1st available date or TBA)
  * Pick-Up date and time, Delivery date; From and To (customer, city, phone, CF actual or estimated, job location)
  * Delivery Company (the carrier, or the foreman before a carrier is chosen), Lot / Color / Range, Pads, Broker, Operation Notes (the job's notes)
  * Driver, Phone # and a signature line (filled in when a driver is chosen)
  * **Total For Services** (grand total), **Customer Payments** (deposit + paid), **Customer Move Balance**: only for people who may see money.
* **The client: "forgot to add lot number and color" on the Storage Job ID label.** The label now has a **Lot / Color** line (lot, color and range, e.g. 690375 / Red / 1-120).
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/verify.php`, Ctrl+F5.

## 1.80.0 - Storage Job ID label (A4)

* **The client: a "Storage Job ID" sheet printed from the program, A4, large font.** Every job page has a **Print Storage Label** button. It opens a full **A4** page with the **company logo from Settings** at the top, red and blue stripes, the title **Storage Job ID**, and in large type: **Customer Name, Job Number, Moving To, Pick Up Date, Delivery Date**. The print window opens by itself.
  * Delivery Date: the delivery date once the job is delivered; before that the **1st available date**, marked "(1st available)"; if that is TBA the line is left blank to write on.
  * Long names or addresses get a smaller font, so the sheet always fits on one page.
  * In the print window choose paper size **A4** and scale **Default**. Only this sheet prints edge to edge; invoices and statements print as before.
  * Everyone who can see jobs can print it; no new permission.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/verify.php`, Ctrl+F5.

## 1.79.0 - Recent Invoices moved to the bottom of the dashboard

* **The client: "move this section to the bottom."** The **Recent Invoices** list is now at the **bottom of the dashboard**, below the job figures and recent activity. The Total Carriers / Total Drivers / Total Invoices cards stay on top. Nothing else changes.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/verify.php`, Ctrl+F5.

## 1.78.1 - polish: storage hints, laptop-width lists, wording

* **Jobs in Storage** now says when a waiting job will move to Ready: "Moves to Ready on DATE" (its 1st available date is more than 30 days away), or "Ready once the 1st available date is known" (TBA).
* **Job lists on a laptop-width screen** (below about 1600 px): the pinned button column (Stage / In Transit / View / Edit) was squeezed to one letter per line when the table scrolled sideways. It now keeps its width. Wider screens are unchanged (every column on one screen).
* Wording brought in line with 1.78.0: Ready for Delivery says "picked up up to yesterday"; `php cli/verify.php` notes that the pickup date is required on a job's next save; the assumptions note which older calendar rules 1.78.0 replaced.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/verify.php`, Ctrl+F5.

## 1.78.0 - today's pickup stays in Future Jobs; the calendar shows every job

* **The client: "today job still in future if I am picking it up after."** A job whose pickup date is **today** now stays in **Future Jobs** for the day. From tomorrow it moves on by itself to Jobs in Storage and Ready for Delivery / More Than 30 Days. Those sections now hold jobs picked up **before today**. A job with no pickup date is handled as before. The storage fee is not changed.
* **The client: "in the calendar make appear all jobs, past and future."** The **Calendar** now shows **every job** on its pickup date: past and future months, any status (Booked, Stage, In Transit, Delivered, On Hold, Cancelled), each with its status badge. **Cancelled jobs are faded and crossed out.** Deleted jobs and jobs with no pickup date are not shown. Second pickups (trip entries with the activity Pickup) are shown for past days and for every status too. The title reads "Pickups: N".
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.77.1 - pickup date required

* **The client: "keep pickup date required."** A job cannot be saved from the job form without a **pickup date** (it is marked with `*`). Only the 1st available date may be left empty (TBA).
  * An existing job that has no pickup date shows a message on its next save until one is entered; nothing is changed in the database.
  * Import is unchanged: a file row without a pickup date is still imported (like Broker, the rule is on the form only).
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.77.0 - 1st available date can be TBA

* **The client: "some jobs don't have available date. need to be optional/TBA."** The **1st available date is now optional.** Leave it empty when it is not known yet; the job shows **TBA** on its page, in the lists, on the dashboard and in the import preview.
  * **A TBA job is never Ready for Delivery.** Once picked up it waits in **Jobs in Storage**; before its pickup date it stays in **Future Jobs**.
  * **A picked-up job whose 1st available date is more than 30 days away** (the Ready-for-delivery limit in Settings) is not Ready either: it waits in Jobs in Storage until the date comes within the limit.
  * A job picked up more than 30 days ago still shows in More Than 30 Days (it carries the storage fee), TBA or not.
  * Sorting by 1st available date lists TBA jobs last.
  * **Storage fee:** when the fee is counted from the 1st available date, a TBA job is counted from its pickup date.
  * **Import:** an empty cell, or `TBA`, `TBD`, `N/A`, `unknown`, in the 1st Available Date column is imported as TBA. The column is no longer required.
  * Jobs in Storage now also holds picked-up TBA jobs, so its count can be higher than Ready for Delivery + More Than 30 Days + on hold.
* **Migration 045** makes the column accept an empty value (no data is changed; the index is rebuilt). **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.76.0 - Jobs in Storage tab

* **The client: "Jobs in Storage" at the top of the job list.** A new tab (and sidebar link), after More Than 30 Days, lists the jobs whose goods are **in the warehouse now**: **Booked or On Hold, and already picked up** (pickup date today or earlier; a job with no pickup date is included, as in Ready for Delivery). The longest in storage come first, with the usual columns, search, filters and CSV / Excel export.
  * Staged and In Transit jobs are on a truck, so they are not listed; future pickups, delivered, cancelled and deleted jobs are not listed either.
  * The count equals Ready for Delivery + More Than 30 Days + the picked-up jobs on hold.
  * Everyone who can see jobs sees it; no new permission.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.75.3 - old application removed from the repository

* **The folder `Old_Application_source_code/`** (the client's previous application, kept for reference, never used or served by Job Tracker) **is removed from the repository**. Job Tracker itself is not changed.
  * After `git pull` the folder disappears from the server too. Nothing in Job Tracker reads it.
  * It is still in the repository's history (nothing was rewritten): `git archive 04e155b906e7 Old_Application_source_code | tar -x` brings it back if it is ever needed.
  * **Action for the owner:** the old `config/db.php` is still readable in the public history, so **change that database password** on the server where it was used, and anywhere it was reused.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.75.2 - project check: every page, docs and verify

* Checked the whole app page by page in a browser (desktop and phone, Admin and Staff): no PHP warnings, no browser or security-policy errors, no sideways scrolling on a phone.
* **`php cli/verify.php` now lists delivered jobs with no delivery date.** Their storage fee cannot be worked out: open each one, enter the delivery date and save, and the fee is counted to that day.
* Docs brought up to date: the README mentions that the storage fee stops at delivery and that correcting a carrier invoice corrects its jobs; the test plan shows the current numbers (about 3,500 checks, 132 routes).
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.75.1 - checked and polished: carrier invoice fill-in, storage fee at delivery

* **Carrier invoice (fix):** when a carrier invoice had filled in a job's carrier and driver (1.74.0), correcting a typo in the invoice's **Carrier** was refused ("job belongs to carrier ..."). Now the correction saves, and the jobs follow it: a carrier, driver or driver phone that **this invoice filled in** (and nobody changed since) takes the corrected value. Anything typed on the job itself still stays, and a job whose own carrier is different still cannot go on the invoice.
  * The Audit Log now shows the old value of each field the invoice changed, and the entries come after the invoice's own entry.
* **Storage fee:** a delivered job with no delivery date now says so on its page ("enter the delivery date to work it out") instead of "delivered before the fee started".
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.75.0 - storage fee stops at delivery

* **The client: "the storage fee stops after delivery, ensure it."** A delivered job's storage fee is now **frozen** at what it was on its **delivery date**:
  * It never counts up to today. A delivered job with **no delivery date** is counted to the day it was marked delivered; if that is missing too, it keeps the fee it already has (before, such a job kept growing every day).
  * Changing the storage **rate, mode, days or basis** in Settings, and recording a **storage payment**, no longer change a delivered job's fee (before, a later re-check could re-count it with the new settings).
  * It is worked out again only when someone edits **that job's** CF, pickup / 1st available / loaded / delivery date, or types an **override**. **Reopening** a job starts the fee again, as before.
  * The job page says **"Stopped at delivery on DATE ... (no longer grows)"**.
* No migration, nothing deleted; fees already stored are not changed by the upgrade. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.74.0 - carrier invoice fills in the job's carrier and driver

* **The client: "I created an invoice with the carrier and the driver; Move to Stage asks for the carrier and the driver again. Can it be automatic?"** Saving a **carrier invoice** (new or edited, typed or from a statement) now fills in each job on it that has **no Carrier or no Driver yet** with the invoice's **Carrier**, **Driver** and the **driver's phone**. **Move to Stage / Move to In Transit** then opens with them filled in: check and press the button.
  * Nothing is overwritten: a carrier, driver or driver phone already on a job stays as it is. Voided invoices, company invoices and deleted jobs are left alone.
  * Each job that is filled in gets an entry in the Audit Log naming the invoice.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5. (If 1.73.0 is not installed yet, also `php cli/seed.php` and `php cli/sync-roles.php --apply`.)

## 1.73.0 - Notice Board

* **The client: "a note option where we can note anything, for example an important notice."** New **Notice Board** at the top of the **Dashboard**:
  * A notice has a **title**, an optional **message** (line breaks kept), a **priority** (Info, Important, Urgent), an optional **Show until** date (it leaves the board after that day) and **Pin to the top**.
  * Everyone who can see the Dashboard reads the notices. An **Urgent** notice is also a **red banner at the top of every page** until each person presses **Got it** (for themselves only); if the notice is changed, the banner comes back for everyone.
  * **Administration -> Notices** (Admin and Manager, new permission *Write, edit, archive and restore notices*): post, edit, **archive** and **restore**, with Live / Expired / Archived tabs. Notices are never deleted; every change is in the Audit Log.
* **A migration (044)**: two new tables (notices, notice_dismissals); nothing existing is changed.
* **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php`, `php cli/seed.php`, `php cli/sync-roles.php --apply` (gives Manager the new permission), `php cli/verify.php`, Ctrl+F5.

## 1.72.0 - Total to BH once per job on a trip; Deleted Jobs in the sidebar

* **The client: "a pickup can take a couple of days, so I assign the same job again and again on the same trip, which is good, but the Total to BH should be only 1 time."** On a trip, a job's **Total to BH now counts once**: on its first entry by date. The later days of the same job show **"counted on"** that date instead of an amount, and the trip's **Total to BH** adds the job only once (before, a $2,000 job on three days showed $6,000). The trip **CSV export** follows the same rule. Entering the same job on several days works as before.
  * Nothing is deleted or changed in the database: an amount stored or typed on a later day's entry is kept, it is only not counted twice.
  * Another trip with the same job counts it on that trip.
* **The client: "how do I find deleted jobs? I want to restore deleted jobs."** Deleted jobs were already kept in the Trash (All Jobs -> Trash). The sidebar now has **Deleted Jobs** under Jobs, for the people who may delete and restore jobs (Admin, Manager): each job has a **Restore** button and comes back with all its data and the same Job #.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (043 and 038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.71.3 - README: picture of the job workflow

* **README section 3** now opens with a picture of the job workflow (`docs/images/job-workflow.svg`): Booked, Stage, In Transit and Delivered in order, the moves to On Hold and Cancelled, and every way back (Back to Booked, Resume, Reopen, Reopen as booked), with what each move asks for. The text and the earlier diagram are unchanged.
* No code change. No migration. **Upgrade:** `git pull origin main` (nothing else needed).

## 1.71.2 - README rewritten for the owner

* **README.md rewritten** so the owner can understand the whole software from one page: what each module does, how a job moves through the statuses, the money formulas, roles and permissions, an annotated **folder tree**, installing on a new server, upgrading, daily tasks and backups, every command-line tool, security, testing and an index of the documentation. The old README still said version 1.22.0.
* No code change. No migration. **Upgrade:** `git pull origin main` (nothing else needed).

## 1.71.1 - check of today's changes (1.67.0-1.71.0)

* **Every change of the day was checked again** (Add New Job, search, Reference, carrier and driver required, trip page buttons), with extra tests of the edge cases. Two small things were corrected:
  * **Search by foreman** no longer finds a job through an entry of a **deleted trip** (only trips that still exist count).
  * The **Stage / In Transit** button on a list row now says it asks for **the carrier and the driver** (it said only the carrier).
* Confirmed as correct: Miles values become Reference exactly as typed (593.00 to 593, 12.50 to 12.5, 0.75 stays); the export has the Reference column and a reference starting with = is made safe for spreadsheets; a staged job without a driver gets the dialog from the list, one with both still moves with one click.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (043 and 038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.71.0 - trip page: Remove and Move moved to the right, away from the Job #

* **The client: "the Remove button next to the Job # is risky; sometimes Remove is clicked instead of the job id. Move it to the right side."** On a trip page, **Move** and **Remove** are now in their own last column, **Actions**, at the right end of each entry; the Job # cell has only the job link. **Remove** is the last button and still asks for confirmation before taking the entry off the trip (the job and the trip are never deleted).
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (043 and 038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.70.0 - a job in Stage or In Transit must have a carrier and a driver

* **The client: "when jobs are in transit, carrier and driver required please".** Until now only the carrier was required; the driver could be left empty.
  * **Move to Stage / Move to In Transit:** the dialog now requires the **carrier and the driver** (the driver phone stays optional).
  * **A staged job without a driver** is asked for one when it goes In Transit (before, it moved with one click if it had a carrier).
  * **Edit:** on a job in Stage or In Transit, Carrier and Driver can be changed but not emptied.
  * **Jobs saved earlier without a carrier or driver are not changed.** Their page shows a yellow note ("Driver missing", "Carrier and driver missing"); the next Edit asks for them.
  * Delivered jobs, the other moves (On hold, Cancel, Back to Booked, Reopen) and the CSV import are as before.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (043 and 038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.69.0 - Reference replaces Miles on every job

* **The client: "replace the field Miles with Reference; we don't need miles".** A job now has **Reference** (any text, up to 100 characters, e.g. REF-1042 or BOL 7781-A) where Miles was: on the job form, the job page, the pickup Calendar ("Ref ..."), import and export (column **Reference**), and the search box (the placeholder says *reference*).
  * **Every Miles value already typed becomes that job's Reference** (593.00 shows as 593, 12.50 as 12.5), so nothing is lost. Jobs without miles have an empty Reference.
  * An import file that still has a **Miles** column (or **Ref #**) fills Reference.
  * The trip sheet's **Mileage** (mile start / end and miles per gallon) is a different thing and stays as it is.
* Migration 043 adds the Reference column and copies the miles into it; the old miles column is kept (unused), nothing is deleted. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (043, and 038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.68.0 - All Jobs search: phones in any format, foremen on trip entries

* **The client: "search by customer, foreman, phone, reference, job lot, carrier, driver on the All Jobs search box, and put it in the placeholder".** The search box already looked in job #, customer, from/to, carrier, driver, phones, foreman, trip, job lot and broker; now:
  * **Phones match whatever the punctuation:** 555-123-4567, (555) 123-4567, 555.123.4567 and 5551234567 all find the same job (customer phone and driver phone). Part of a number works too (e.g. the last 7 digits).
  * **Foreman:** a job is also found by the foreman on any of its trip entries (an entry moved to another foreman), and by the foreman typed on jobs from the old application.
  * The placeholder now says what can be searched: *job #, customer, phone, foreman, carrier, driver, job lot, broker, trip*.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.67.0 - "Add New Job" in the sidebar

* **The client: "under All Jobs you can create an option Add New Job?"** The sidebar now has **Add New Job** right under **All Jobs**; it opens the new-job form (the same form as the **New job** button on the job list, which stays).
* It is shown only to users who may create jobs, and it is highlighted while the new-job form is open (All Jobs stays highlighted on the job list and on a job's own pages).
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.66.0 - "What's new": the list of changes in the app, for a limited time

* **Requested so the buyer can see every change in detail during the 30 days before going to production.** Administrators now have **What's new** in the menu under their name (and the version number in the footer opens it): every version, newest first, with the one installed now marked; the recent 15 are open, older ones are folded away.
* It is **temporary**: it is shown until **10 Jan 2027** and then disappears by itself (menu and page). **Settings, "Show What's new until"** can give it more time or switch it off now (empty date). Managers and Staff do not see it.
* The steps for upgrading the server are left out of the page; everything shown is plain text from this file (nothing in it can add anything to the page).
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.65.0 - take a job off one trip or move it to another foreman; a trip with jobs cannot be deleted

* **The client (11 Dec, trip C1127): "I want to delete a job from a specific trip, not the whole trip and not from the board; maybe I want to assign it to a different foreman"**, and the main trip should not be deletable.
  * **Trip page:** each entry has **Remove** (takes that one entry off the trip) and **Move** (opens the job page to move it).
  * **Job page, Foreman trips:** for each trip, **Remove from trip** (all the job's entries on that trip) and **Move to trip / foreman** (all its entries, with their expenses, go to the chosen trip; entries that had the old trip's foreman count for the new one, and the job gets the new trip and foreman).
  * **The job is never deleted** and stays on the board; when it has no entry left on a trip it is no longer assigned to it (it keeps its foreman). What a removed entry held is kept in the audit log.
  * **A trip with jobs on it cannot be deleted** (the button is greyed out and the server refuses). Remove or move its jobs first; an empty trip can still be deleted.
* No migration. **Upgrade:** backup, `git pull origin main`, `php cli/migrate.php` (038-042 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.64.1 - final check: a renamed job stays on its invoices

* **Final check of today's changes** (1.61.0-1.64.0). One more problem of the same kind was found: an **invoice line keeps a copy of its job's number**, and saving an invoice links each line by that number. After a job was renamed, the line showed the old number and the next **Save** of that invoice quietly **cut the line off its job** (its Bal. Due no longer followed the job, and the job could be put on a second invoice).
  * Renaming a job now gives its lines on invoices that are not voided the new number, so they stay linked. **Voided invoices are left exactly as they were.**
  * **Migration 042** repairs lines of non-voided invoices still linked to a job renamed earlier. A line already cut off by an earlier save cannot be recognised safely; if one shows up, type its Job # again on Edit and save.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`** (needed: 042, and 038-041 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.64.0 - trip edit: the other copies of a job on a trip follow it too

* **The client (11 Dec): "verify if there are any issues like that on trip edit".** A check of the trip form found four more problems of the same kind, all fixed:
  * **Changing an entry's Job # to another job** kept the old job's From / To. Now the entry takes the new job's places (a place typed for the entry is kept).
  * **Changing a job's From or To** left its trip entries with the old places. Entries that had the job's place now follow it; an entry with its own place (such as Warehouse) keeps it.
  * **Giving a trip another foreman** left its entries under the old foreman, so **By foreman** counted their expenses for the wrong person. Entries that had the trip's foreman now follow it; an entry given its own foreman keeps it.
  * **A trip with a job in the Trash** could no longer be saved ("job was not found"). It saves now; the entry stays as it is.
* No migration. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php` (038-041 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.63.0 - a renamed job shows its new number on its trips

* **The client (11 Dec, job X6276399 on trip C1127): "when I edit and enter a new job id it does not update; after going to the trip it shows the old one".** A trip entry keeps a copy of its job's number and customer, and renaming the job did not update it, so the trip kept the old number (and the trip could then no longer be saved: "job was not found"). Now:
  * **Renaming a job (or changing the customer name) updates all its trip entries.**
  * **A trip whose entry still shows an old number saves normally**: a saved entry whose Job # was not changed stays linked to its own job (even if another job now uses the old number) and takes the job's current number.
  * **Migration 041** gives entries renamed before 1.63.0 their job's current number (only that copy is changed; nothing is deleted).
* **Why the save could look ignored:** since 1.62.0 a job needs a **Broker**; X6276399 has none, so Save was refused with the message only next to the Broker box. A refused job save now also says **"The job was not saved"** with the reasons at the **top** of the form.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`** (needed: 041, and 038-040 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.62.0 - record customer payments on a job; the broker is required

* **The client (11 Dec, on a job's Paid / Balance due): "here also I want payment record; sometimes the customer pays some money and keeps paying, to reduce the balance due".** The job page has a **Payments** box: amount, date and an optional note (Zelle, check number). Each payment is **added to Paid** and the **Balance due goes down** (Total to BH - Paid - Discount - Paid at delivery, as before); the Bal. Due on the job's open carrier invoices follows. **Remove** takes a payment back. A payment above the Balance due, of 0 or dated in the future is refused. What was already in Paid stays (shown as "paid before the payments below"). Once a job has payments, **Paid is locked on the job form** (it is their total). Audited (job_payment_added / job_payment_removed).
* **The client (11 Dec): "I want the broker to be required".** New Job and Edit Job refuse a job with no **Broker**. Older jobs without one keep it empty until they are next saved; a CSV import keeps the broker optional.
* **Migration 040** adds the table `job_payments` only; no job is changed.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`** (needed: 040, and 038/039 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.61.0 - remove one entry from a trip; invoice Bal. Due filled when 0.00; Labor never pre-filled

* **The client (11 Dec, on a trip): "we need to delete individual jobs if it is a mistake, not the whole trip".** The trip form (Edit) has a **Remove** tick at the start of each saved entry. Tick it and **Save changes**: only that entry is taken off the trip; the others and the trip stay. The row is greyed out while ticked (untick or Cancel to keep it). The change is in the audit log.
* **The client (11 Dec, on an invoice): "balance due is not coming automatically".** On saving a carrier invoice, a line whose **Bal. Due is 0.00** now also takes the job's Balance due (before, only an empty box was filled, so lines saved as 0.00 earlier stayed 0.00). Open the invoice, **Edit, Save changes** and the lines are filled. A job that really owes nothing stays 0.00; a Bal. Due you type yourself is kept.
* **The client (11 Dec): "labor cost on the invoice should not be copied from trips; it is a different labor; it needs to be empty".** The app never copies a trip amount into an invoice: Labor cost starts empty on a new invoice. The boxes of the invoice (Labor, Pads, Paid and the lines) now tell the browser not to fill them in with values typed before (browser autofill), which is what could put an old amount there.
* No migration. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php` (038 and 039 if not yet run), `php cli/verify.php`, **Ctrl+F5** (page script and style changed).

## 1.60.0 - record payments on an invoice (partial payments)

* **The client (10 Dec, on an invoice's Payment box): "I need to record payment. Sometimes people make partial payments".** Each invoice now has a **Payments** box: Total due, Paid so far, Balance, the list of payments (date, amount, note, who recorded it) and **Record payment** (amount, date, optional note such as a check number). A part of the balance is fine. The invoice header shows **Part paid · $X left**; the invoice (also when printed) shows Payments received and the Balance.
* **When the payments reach the Total Due the invoice is marked Paid** on the date of the last payment. **Remove** takes a payment back (audited); if something is owed again a paid invoice opens again. A payment above the balance, of 0, or dated in the future is refused; a voided invoice takes no payment. **Mark as paid** without a payment still works as before.
* **Migration 039** adds the table `invoice_payments` only; no invoice or job is changed.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`** (needed: 038 and 039 if not yet run), `php cli/verify.php`, Ctrl+F5.

## 1.59.0 - an invoice line is filled from its job when saved (except the CF)

* **The client (10 Dec, on DI-10): "when I add a line it doesn't copy the information. I want it copied automatically, except the CF".** The page fills a line when a Job # is typed, but on the live site that did not happen for the added lines. Now **saving a carrier invoice fills every empty box of a line from its job**: company, customer, phone, from, to, Bal. Due and Rate. **The CF is never filled** (you type it). Anything you typed yourself is kept. This works whatever the browser does, for new invoices and for Edit lines.
* When the page cannot fill a line while you type, it now says so under the Job # ("Could not fill the line just now (...)") instead of staying silent, so the cause can be found.
* No migration. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php` (038 from 1.58.0 if not yet run), `php cli/verify.php`, **Ctrl+F5** (the page script changed).

## 1.58.0 - gallons with 3 decimals; add a job to an existing invoice from the job page

* **The client (10 Dec): "gallons must be 3 digits after the point, like 62.347".** The Gallon of a trip entry is kept, shown and exported with **three decimals** (62.347), on the trip form, the trip page (entries, Totals and the trip's Gallons), the "Add daily entry" box and the trips CSV. Miles per gallon uses the exact gallons. Four decimals are refused with a clear message. **Migration 038** widens the column (DECIMAL(10,2) to DECIMAL(11,3)); every existing value stays as it is.
* **The client (10 Dec, beside New invoice on the job page): "also add existing invoices".** The job's Invoices box now has **Or add it to an existing invoice**: a list of the open (not paid, not voided) carrier invoices of the job's carrier, and **Add to invoice**. It opens that invoice with the job as a new line at the bottom (everything filled from the job except the CF, which you type); nothing is saved until **Save changes**. All the earlier rules still apply (one invoice per job, only its own carrier). The list is not shown when the job is already on an invoice.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`** (needed: 038), `php cli/verify.php`, Ctrl+F5.

## 1.57.0 - trip sheet: Gallon next to Diesel

* **The client (10 Dec): "put the Gallon column next to Diesel".** On the trip form, the trip page, the "Add daily entry" box and the trips CSV, **Gallon** now comes right after **Diesel**. It is still fuel, not money: it is not part of Total expenses, and miles per gallon is worked out as before. Only the column order changed.
* No migration. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.56.0 - trip sheet: BH collected and Foreman collected where BH and Foreman were

* **The client (9 Dec, on the trip sheet): "where it says BH change it to BH collected, where it says Foreman change it to Foreman collected", and the BH collected / Foreman collected columns at the end can go.** On the trip form, the trip page, the "Add daily entry" box and the trips CSV, **BH collected** and **Foreman collected** (amounts) are now where BH and Foreman were, and they are no longer repeated at the end (Zelle and Gallon stay there). The Totals row adds them up in that place.
* **Nothing is deleted.** The old BH (free text) and Foreman (pay) columns are no longer typed, but a row that already has them keeps them when the trip is saved again, shows them small under the new boxes ("old BH: ...", "old Foreman: ..."), the trip page notes the old Foreman total when there is one, and the CSV has them last as "BH (old)" and "Foreman (old)". No column is removed from the database.
* No migration. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.55.0 - a trip's entries are listed by date, oldest on top

* **The client (9 Dec, on "Jobs on this trip"): "I would like it sorted by date, oldest on top, newest [at the bottom]".** The entries of a trip are now listed by their **Date**, oldest first, on the trip page, the trip form (Edit) and the trips CSV. Entries with no date come last; entries on the same date keep the order they were typed in. Nothing is saved differently and no entry is changed.
* No migration. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.54.0 - the CF on an invoice line is typed, not copied from the job

* **The client (9 Dec): "this CF, I want to insert it [myself], no need to be copied".** On Invoice / Carrier, typing a Job # (or pressing New invoice on a job page) still fills the company, customer, phone, from, to, Bal. Due and Rate from the job, but **the CF box stays empty**: type it. Nothing else changes: the job keeps its CF, saved invoices are not touched, and Fee = CF x Rate as before.
* No migration. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, **Ctrl+F5** (the page script changed).

## 1.53.1 - review fixes: editing an invoice after its carrier was renamed; user guide brought up to date

* **Fix:** after a carrier is renamed in the Carriers list (its jobs take the new name, a saved invoice keeps the old one), editing that invoice was refused with "job ... belongs to carrier ...". A job that is already on the invoice is now kept when the invoice's carrier is not changed. A job of another carrier is still refused, and changing the invoice to another carrier is still refused.
* **Docs:** the user guide now describes Invoice / Carrier, the required carrier and driver, the New invoice button on a job, one invoice per job, the carrier lock, Bal. Due following the job, and Paid at delivery in the Balance due (it still described the old menus, the "Also include jobs already on an invoice" box and the customer list). UAT step L3 updated the same way.
* No migration. **Upgrade:** as for 1.53.0 (backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5).

## 1.53.0 - an open invoice follows the job balance; trip sheet header stays in view

* **The client (video, 7 Dec): "the balance due on the invoice never changes".** An invoice used to be a snapshot. Now the **Bal. Due of a line on an open invoice (not voided, not paid) follows its job**: change the job's Paid, Discount, Paid at delivery (or anything that changes its Balance due) and save, and the invoice line, the invoice Subtotal and its Total Due are worked out again (Total = Subtotal - CF Pay - Labor - Pads + Paid). Each change is in the audit log. **Paid and voided invoices are records and are never changed.** A line that is not linked to a job is left as typed.
* **Migration 037** brings the open invoices saved before this version in line once (after migration 036 took Paid at delivery off the job balances). Only open invoices with job lines are touched; nothing is added or deleted.
* **Trip sheets: the column titles stay in view** (client video, 15 Nov: "I need to freeze the header"). On the trip form and the trip page the entries scroll inside their box and the header row (Job #, Date, Activity, ...) stays on top.
* Checked again from the client's older videos (1 Nov): a Job # can be used for only one job (a second New Job with the same number is refused, also in the database), while a trip can have the same job on several days, each with its own expenses, all in the trip total.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`** (needed: 036 and 037), `php cli/verify.php`, Ctrl+F5.

## 1.52.0 - a job is billed only to its own carrier, and keeps it

* **The client found job 200 on DI-6, DI-7 and DI-8, each for a different carrier** ("I cannot bill to different carrier same job; once a job is assigned a carrier and got an invoice, it cannot be assigned to any other invoice and carrier"). On top of v1.50.0 / v1.51.0 (a job on only one open invoice):
  * **a carrier invoice can hold only jobs of its own carrier**: a job whose carrier is KEN cannot go on an invoice for HH ("Line 1: job 200 belongs to carrier KEN, not HH ..."). A job with no carrier yet can go on any. The Job # box warns as you type;
  * **the carrier of a job on an open invoice is locked**: the job form and Move to Stage refuse another carrier ("This job is on DI-6, so its carrier cannot be changed. Void that invoice first."). The rest of the job can still be edited.
* Voiding the invoice frees the job (another invoice, another carrier).
* Invoices saved before this version are not changed; `php cli/verify.php` reports jobs on more than one invoice so the extra ones can be voided.
* No migration, no database change. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.51.0 - a job on only one invoice, of any kind

* **The client found a job on DI-5 and CI-3** ("one job must be in 1 invoice, it cannot be double"). v1.50.0 only counted carrier invoices; the company invoice (CI) was made from the carrier invoice with the "Company invoices" button. Now **a job can be on only one invoice that is not voided, carrier or company**:
  * typing a carrier or company invoice with a job that is already on any open invoice is refused, naming that invoice;
  * **company invoices are no longer made from a carrier invoice**: the "Company invoices" / "Generate company invoices" buttons are hidden and the action is refused;
  * a statement saved as an invoice takes only the jobs that are on no invoice yet (the "Also include jobs already on an invoice" tick is gone);
  * the job page offers "New invoice" only while the job is on no open invoice; the Job # box says when it is.
* **Nothing saved before is changed.** A carrier invoice still lists the company invoices made from it, with a note to void the ones not needed; `php cli/verify.php` warns "Jobs on more than one invoice (not voided)" with how many.
* The old behaviour is kept behind one setting (`one_invoice_per_job` in `app/Config/app.php`, on by default), so nothing is deleted.
* No migration, no database change. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.50.0 - a job on only one carrier invoice

* **The client found a job on 2 invoices.** Until now "a job only once" was checked inside one invoice; a job already on another invoice only got a warning. Now **a job can be on only one carrier invoice (DI) that is not voided**: saving a second one is refused with the invoice it is on ("Line 2: job 4321 is already on DI-1 ..."). Editing that same invoice is still allowed.
* To move a job to another invoice: remove it from the first invoice, or cancel (void) the first invoice; then it can go on a new one.
* The job page shows no "New invoice" button while the job is on an open carrier invoice (it links that invoice instead); the Job # box on the form says the line cannot be saved.
* **Doubles saved before this version are not changed.** `php cli/verify.php` now warns "Jobs on more than one carrier invoice (not voided)" with how many, so the extra invoice can be voided or edited by hand.
* No migration, no database change. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.49.0 - Paid at delivery reduces the Balance due

* **The client's answer:** "paid at delivery should reduce balance due". **Balance due = Total to BH - Paid - Discount - Paid at delivery.** Example from the client: 20,500.00 - 12,000.00 - 1,999.97 - 4,000.00 = **2,500.03**. The job form works it out as you type; the server works it out again when saving.
* **Migration 036** takes Paid at delivery off the stored Balance due of existing jobs that have a Total to BH and a Paid at delivery (one UPDATE; nothing is added or deleted). A job with a typed balance and no Total to BH is left as it is. Everything that shows the balance (lists, dashboard outstanding balance, invoices filled from a job) follows.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`** (needed this time), `php cli/verify.php`, Ctrl+F5.

## 1.48.0 - New invoice from the job page

* **The job page's Invoices card has a "New invoice" button** (client request). It opens Invoice / Carrier with this job already on the first line (company, customer, phone, from, to, balance, CF and rate) and the job's carrier and driver filled in; everything can still be changed. Back and Cancel return to the job.
* If the job is already on an invoice, the form says so at the top. A deleted job is not put on a new invoice. The button needs the Manage invoices permission.
* The invoices a job is on are listed in the same card, each linking to the invoice (as before).
* No migration, no database change. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.47.0 - no "All jobs & invoices" link on the job page

* **The job page no longer shows "All jobs & invoices" beside the customer's name** (client request). The customer page itself is kept (nothing deleted); it is just not linked from the job page.
* No migration, no database change. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.46.0 - Customer first name is a plain box

* **New Job: Customer first name is a plain text box again** (client: "should be first name, not choice from list"). It no longer offers the list of earlier customers, and picking a name no longer fills the last name and phone.
* No migration, no database change. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.45.0 - polish: the same figures and the same names everywhere

* **Job form fix:** on a job with a Total to BH but no Grand total and no Deposit (typical of jobs imported from the old app), changing Paid or Discount set Total to BH to 0 in the form, and saving kept the 0. The form now follows the server's rule: Total to BH is only worked out when there is a Grand total or a Deposit.
* **Trip sheet, the same fix:** clearing Grand, Job Beg and Depo no longer sets a typed Addio / Total to BH to 0.
* **Invoice form:** the fee, subtotal and total shown while typing are now worked out exactly like the saved invoice (whole cents, the rate to 4 decimals, half a cent rounded away from zero), so the preview always equals what is saved (before, a rare negative amount could differ by 1 cent).
* **Names:** a DI is called a **Carrier Invoice** everywhere (printed invoice, lists, dashboard, CSV Type column), like the menu Invoice / Carrier. The dashboard card is **Total Carriers**. The invoice form asks for the **Carrier first**, then the Driver, with shorter column titles.
* The job page no longer says carrier details are added "once the job is in transit" (they are chosen at Stage).
* No migration, no database change. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.44.0 - one invoice menu: Invoice / Carrier

* **Menu (client chat):** one invoice item, **Invoice / Carrier** (the DI form, numbered DI-1, DI-2, ... as before). **Carrier Statement** and **Invoice / Company** are off the menu, and **Carriers / Companies** is now called **Carriers**. Nothing is deleted: saved invoices, company invoices and the statement page still open from their links.
* **The Carrier and the Driver of an invoice are both required.** (An older invoice saved without a carrier needs one the next time its lines are edited.)
* **Typing a Job # fills the rest of the line from the job:** company, customer, phone, from, to and balance (and the CF and Rate when those boxes are empty). Everything stays editable; you type the CF and the Rate. An empty Carrier or Driver box is filled from the job too. A number that is not a job is allowed and just fills nothing.
* **A job can be on an invoice only once:** the same Job # twice on one invoice is refused. Under the box the form also says when the job is already on another invoice.
* If an invoice cannot be saved, the form now says why at the top (before, it came back without the reason).
* No migration, no new permission (the job lookup needs Manage invoices). **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.43.0 - Companies and Carriers are one list

* **The client: "company and carrier is same".** There is now **one menu item, "Carriers / Companies"**, instead of Companies and Carriers.
* The one list has every carrier and every company (name, address, **city**, phone, US DOT, MC). It is the list the Carrier box offers on a job, and the Company on invoices takes its details from it.
* Each row has an **Invoices** button: the invoices where it is the company or the carrier.
* Renaming one with the box ticked renames it on its jobs both as Carrier and as Company / Broker.
* The old Companies addresses (`/companies`, bookmarks) open the Carriers / Companies page.
* **Migration 035:** adds City to the carriers list, copies in every company not already there (same name, letter case ignored), fills empty details of a carrier from the company with the same name, re-points the job links, and gives roles that could manage companies the right to manage the one list. **The old companies table is kept untouched** (no longer read), so nothing is lost.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.42.0 - typed invoices are linked to their jobs

* **An invoice typed on the Invoice / Driver or Invoice / Company form is now linked to its jobs.** Each line whose Job # is a job in the program points at that job (letter case and spaces ignored). Before, only invoices saved from the Carrier Statement were linked; a typed line kept the job number as text only.
* So the **job page lists the typed invoices** it is on, and on the invoice each **Job # opens the job**.
* A line typed before the job exists is linked when that job is added, imported or given that number. A number that is not a job stays a plain line, as before.
* **Migration 034** links the lines of invoices typed before this version. It only fills empty links; nothing is removed, renamed or added.
* `php cli/verify.php` warns about a line whose number is a job but is not linked.
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.41.0 - Driver Tracking and Job Tracking buttons removed

* **The two orange buttons at the top of every page (Driver Tracking, Job Tracking) are removed**, as the client no longer needs them. Their two address boxes are gone from Settings too.
* Addresses saved earlier stay in the settings table but are no longer read; nothing else changes.
* No migration, no new permission. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.40.0 - relationships, step 4: a customer's jobs and invoices

* **The customer on a job page has an "All jobs & invoices" link.** It opens one page with every job and every invoice of that customer.
* There is no separate customer list (the old app had none either): a customer is matched **by phone number** (only the digits count, so "(555) 010-0100" and "555-010-0100" are the same), or **by name** when the job has no phone (letter case and extra spaces ignored).
* Invoices are shown only to users who can see invoices.
* `php cli/verify.php` also runs the customer page and the invoices-of-a-job queries.
* No migration, no new permission (the page uses "View jobs"). **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.39.0 - relationships, step 5: trips and invoices

* Jobs were already tied to their trip and to their invoice lines by id; this release shows those ties where they were missing.
* **The job page lists the invoices the job is on** (DI and CI numbers, linked, marked Open, Paid or Cancelled), next to its trips. Only for users who can see invoices.
* **Drivers and Companies have an "Invoices" button** on each row that opens that driver's or company's invoices.
* No migration, no new permission. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php` (nothing new to run if 1.38.0 is in), `php cli/verify.php`, Ctrl+F5.

## 1.38.0 - relationships, step 3: a job is linked to its broker company

* **Each job now has a link to its broker company** (`broker_id`, Companies list) beside the broker name, the same way as the carrier (1.36.0) and the driver (1.37.0). The name stays as typed; the link is filled from it when the update runs, when a job is added or its broker changed, when a company is added, and after an import.
* **A job whose broker is not in Companies has no link and works as before.** Removing a company unlinks its jobs (they keep the name); renaming a company without renaming its jobs keeps them linked.
* **The job count on the Companies page follows the link** and opens exactly that company's jobs ("Broker: name" on the list, with "Show all brokers").
* `php cli/verify.php` checks the broker link the same way (warnings, not failures).
* **A migration (033):** adds the column and an index and fills the links; nothing is removed or renamed. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.37.0 - relationships, step 2: a job is linked to its driver

* **Each job now has a link to its driver** (`driver_id`) beside the driver name, the same way as the carrier in 1.36.0. A foreman or a helper is a driver with that role, so a job driven by a foreman is linked to him too. The name stays as typed; the link is filled from it when the update runs, when a driver is picked or typed on a job (Stage dialog or Edit), when a driver is added to the list, and after an import.
* **A job whose driver is not in the list has no link and works as before.** Removing a driver unlinks his jobs (they keep the name); renaming a driver without renaming his jobs keeps them linked.
* **The job count on the Drivers page follows the link** and opens exactly that driver's jobs ("Driver: name" on the list, with "Show all drivers").
* `php cli/verify.php` checks the driver link the same way as the carrier's (warnings, not failures).
* **A migration (032):** adds the column and an index and fills the links; nothing is removed or renamed. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.36.0 - relationships, step 1: a job is linked to its carrier

Client: "a relationship between Company, Driver, Broker, Customer, Job, Trip and Invoice; the rest is queries". Done one list at a time, carrier first, in the safest way: nothing that works today is changed.

* **Each job now has a link to its carrier** (`carrier_id`) **beside** the carrier name. The name stays exactly as it was typed and printed; the link is filled from it (letter case ignored) when the update runs, when a carrier is picked or typed on a job, when a carrier is added to the list, when jobs are imported and when the old Settings list is copied.
* **A job whose carrier is not in the list simply has no link and works as before.** Removing a carrier from the list unlinks its jobs (they keep the name). Renaming a carrier without renaming its jobs keeps the jobs linked to it.
* **The job count on the Carriers page now follows the link** (it also still counts a job that is not linked yet but carries the name), and opens **exactly** that carrier's jobs (before, "Ken" also showed "Kenth"). The job list says "Carrier: name" with a link to show all carriers again.
* `php cli/verify.php` checks the link: jobs linked to a carrier that is gone, and jobs whose carrier is in the list but not linked (a warning, not a failure).
* **A migration (031):** adds the column and an index and fills the links; nothing is removed or renamed. **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.
* **Next steps (one at a time, same way):** Driver, Broker, then Customer (if the client wants a Customer list), then Trip and Invoice.

## 1.35.0 - a place to add a carrier, and following the links between lists

Client: "I cannot put a carrier. No place to insert new carriers", and "if we can do a relationship in these 7 categories (Company, Driver, Broker, Customer, Job, Trip, Invoice), the rest simply make queries".

* **"+ Add a new carrier"** is now written beside the Carrier box on a job's Edit form and in the Stage / In Transit dialog (for people who may manage carriers). It opens the Carriers form in a new tab, so a half-typed job is not lost. Typing a new name in the box and saving still adds it.
* **Type-or-pick boxes (Carrier, Driver name, Broker) show a chevron** at all times, so it is plain that a list can be picked from and a new name typed.
* **The job counts on Carriers, Drivers and Companies are links:** they open the list of those jobs (a carrier's, a driver's, a broker's). A company, carrier or driver with no jobs has no link.
* **Not done on purpose (waiting for the client's answers):** turning the name links between Job, Carrier, Driver, Broker and Customer into real database links, a Customer list, and printing a carrier's details on invoices. These change the live data model, so they should not be guessed.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.34.0 - trip mileage, miles per gallon, and the collection columns

From the client's sheet "Trip": Begins date, Ends date, **Mile start, Mile ends, Total mileage, Mileage per gallon = Total mileage / Total gallons**; and on the entries: To BH, **Zelle, BH collected, Foreman collected**, ..., **Gallon**.

* **Mile start and Mile end** on the trip (the trip form). **Total mileage = Mile end - Mile start** (a Mile end below the start is refused). The trip page shows `10,000 -> 10,450.5 = 450.5 miles`.
* **Four new columns on every entry:** **Zelle, BH collected, Foreman collected** (amounts) and **Gallon** (fuel). They are on the trip form, the "Add daily entry" box, the entries table (with totals) and the trips CSV. **They are not part of "Total expenses"** (that stays the six expense columns).
* **Miles per gallon = total mileage / total gallons** (the sum of the Gallon column), shown on the trip page when both are known.
* The collections, gallons and miles per gallon need **trips.financials**, like the expenses. The mileage itself is visible to everyone who may see trips.
* **Nothing was removed:** Grand, Job Beg, Depo, Addio, Total to BH and the foreman's pay are all still there (the client has not yet said whether they can go: question 5). "To BH" is the existing Total to BH.
* **A migration (030).** **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.33.0 - a driver can be a Foreman or a Helper

From the client's sheet: "Driver can be Foreman or just driver", Driver: Foreman | Helper.

* **Role on every driver:** Driver (the default), **Foreman** or **Helper**, chosen on the driver's form, shown in the Drivers list, and a filter (All / Driver / Foreman / Helper).
* **A Foreman is kept in the Foremen list that trips use, by name, both ways.** Make a driver a Foreman and a foreman of that name is created (or reactivated); rename him and the foreman is renamed (his trips follow); change his role away from Foreman and the foreman is deactivated (his trips are kept, nothing is deleted). A foreman added or renamed on the Foremen page is also a driver with the role Foreman.
* **The existing foremen are copied into Drivers** (with their phone); a driver who already has the same name just gets the role. No foreman, trip or job is changed.
* Every role is offered in the job's **Driver name** box, so a foreman can be the job's driver.
* **Not done:** the sheet's "L name" (last name) is not a separate box; the Name box holds the full name, like the job's one Driver name box. The Foremen page is kept (it is the same list, seen from the trips). Whether it should disappear (question 3) is still to be decided.
* **A migration (029).** **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.32.0 - an "Original" amount on the closing-sheet lines

From the client's sheet "invoice / closing sheet": Job #, Customer name, From, To, A.CF, Rate, Balance due, **Original**, Remarks.

* **Original** is an optional amount on every invoice line, shown beside **Bal. Due** (and totalled in the TOTALS row). **It is not part of any sum**: Subtotal, CF Pay and Total Due are worked out as before. It is typed on the "New invoice" / "Edit lines" form (a minus is allowed) and shown on the invoice only when some line has one. A company invoice made from a driver invoice keeps it; the lines CSV has an Original column.
* **The old program's "New Bal." column is now the line's Original when it is imported** (a 0 stays empty). It used to be added to the line's remarks as "[Original Bal. 10.00]"; nothing is added to the remarks any more.
* Invoices saved from the Carrier Statement have no Original (a job has no such figure); you can add one with Edit lines. **The Carrier Statement page itself still has no Original column** (the client said earlier it was not needed; the meaning of the sheet's "Original" is still to be confirmed, question 6).
* **A migration (028).** **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.31.0 - Discount and Paid at delivery on the job

From the client's sheet "Customer". The two money fields it lists that the job did not have.

* **Discount** (an amount in dollars): taken off the customer's bill. **Balance due = Total to BH - Paid - Discount** (Total to BH is still Grand total - Deposit). A blank discount is 0, so no existing balance changes. The balance on the form updates as you type.
* **Paid at delivery:** the amount the customer paid when the job was delivered. **It is recorded and shown only; it does not change the Balance due**, because it is not yet clear how the client wants it counted.
* Both are on the job form (Cargo & money) and on the job page, for people who may see or edit the money; Staff cannot set them or see them. Changes are in the audit log. **Not added to the CSV export and import yet.**
* **Assumptions waiting for the client's answers (questions 1 and 2):** the discount is an amount, not a percent, and comes off the balance; Paid at delivery is separate from Paid. Both are easy to change.
* **A migration (027).** **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/verify.php`, Ctrl+F5.

## 1.30.0 - Carriers: a page with phone, address, US DOT and MC

From the client's hand-drawn sheet "Carrier/Company": company name, phone, address, US DOT, MC#.

* **New menu item Carriers** (and a table): the carrier companies with **name, address, phone, US DOT and MC number**. Add, change (the name too, with a tick to rename it on its jobs as well), remove (jobs and invoices keep the name), search (name, address, phone, DOT, MC). **Carriers on jobs that are not in the list** are shown with an "Add to the list" link.
* **This table is the list the Carrier box offers** (job form, Stage / In Transit dialog). A carrier typed on a job is added to it, as before. **The old list in Settings is copied into the table once** (the first time it is read; a comma at the end of a line is dropped); nothing changes on any job. **The Settings page no longer has the Carriers box**; it points to the Carriers page.
* New permission **carriers.manage** (Admin and Manager hold it by default). Adding, changing and removing are in the audit log.
* **Not done yet (waiting for the client's answer to question 7):** printing the carrier's DOT, MC, phone and address on the closing sheet / invoice.
* **A migration (026).** **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, `php cli/migrate.php`, `php cli/seed.php`, `php cli/sync-roles.php --apply` (gives Managers the new permission), `php cli/verify.php`, Ctrl+F5.

## 1.29.0 - the dashboard has the old application's top

* **Dashboard Overview:** three cards at the top of the dashboard, like the old program: **Total Companies** (blue, opens Companies), **Total Drivers** (green, opens Drivers) and **Total Invoices** (purple). Invoices that are void are not counted.
* **Recent Invoices:** the latest six invoices (newest invoice date first) as rows (blue = company invoice, green = driver invoice) with the number, the name, the number of jobs, the customers (up to three), the total and the date; a row opens the invoice. This replaces the short list that was inside the Invoices box, which keeps its open / not settled / paid in 30 days figures.
* The job figures, overdue jobs, trips and activity are all still on the dashboard, below. The overview is shown to people who may see invoices (Staff see the dashboard as before). The cards show 0 until companies and drivers are added or imported.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.28.1 - commas at the end of a carrier line are ignored

* **A comma or semicolon at the end of a carrier name is dropped** ("ken," is "ken"), in Settings, in the list, and when a carrier is typed on a job. A list written like `ken,` / `dylan,` used to be saved with the commas and showed "ken," in the drop-down. A comma inside a name (Acme, LLC) stays. The list in Settings is still one carrier per line.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.28.0 - type a carrier, and drivers and customers you have used are remembered

Client: "I don't want to type the same customer, driver, company/carrier again and again", "how can I add carriers", "I have no room to put carrier".

* **Carrier: pick or type.** On the job's edit form and in the Stage / In Transit dialog the Carrier is a box you can type in, with the list to pick from (it was a drop-down that could not take a new name). **A new carrier you type is added to the carrier list** (and offered next time); the same name in another letter case is not added twice; a name with `<` or `>` or over 100 characters is refused. The addition is in the audit log as a Settings change. The list can still be edited in Settings. With an empty list nothing changes.
* **Driver: remembered.** A driver typed in the Stage / In Transit dialog or on the job's edit form is saved in **Drivers** with the phone typed beside it, so the next job offers the name and fills the phone. An existing driver is never changed (a phone is filled in only if the record had none).
* **Customer: pick one you served before.** On the **New Job** form, typing in the customer's first name offers customers of earlier jobs; picking one fills the last name and the phone (the phone only if it is empty). The Edit form does not do this.
* Company (the broker) already offered the names used before. No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.27.0 - invoice line rates keep 4 decimals

* **The Rate of an invoice line now keeps 4 decimals**, like the old application (3.125, 3.1250 or 2.5 are all fine; at most 5 digits and 4 decimals). Before, a rate such as 3.125 was shown rounded (3.13) and **changing the lines of an imported invoice would have worked its fee out from the rounded rate**. Now the fee of a line is CF x the exact rate, in whole cents.
* The rate is shown with the decimals it has (at least 2: $2.50, $3.125) on the invoice, in the edit form and in the lines CSV. The import keeps the old rate exactly and only warns about more than 4 decimals.
* **A migration (025)** widens the column only; every value stays as it is. The job's own **Carrier rate stays at 2 decimals** (as agreed).
* **Upgrade:** backup, `git stash`, `git pull origin main`, `git stash pop`, **`php cli/migrate.php`**, `php cli/verify.php`, Ctrl+F5.

## 1.26.2 - checks and documents brought up to date

* **`php cli/verify.php` now also runs the invoice list's new queries** (the Company and Driver drop-downs, the Company / Driver / Customer / Phone filters, the totals list) on the real database, so a MariaDB problem shows up there. It still cannot test saving a typed invoice (it never writes): try that once by hand.
* **The menu item of an invoice's kind stays lit** on its page (view, edit, new): Invoice / Driver for a DI, Invoice / Company for a CI.
* **Documents:** the permission matrix is regenerated (the new routes), the security review covers versions 1.23 - 1.26, the UAT checklist has steps for typed invoices, the list filters, PDF, the logo and the date format (L14 - L18), and the operations guide says the company logo (`storage/branding/`) is not in the database backup.
* No migration, no change in how anything works. **Upgrade:** `git pull origin main`, `php cli/verify.php`, Ctrl+F5.

## 1.26.1 - dashboard unchanged

* **The dashboard is exactly as it was in version 1.25.0.** Version 1.26.0 added totals and a longer invoice feed to it; that change is withdrawn because the dashboard was to stay as it is. Nothing else changed. No migration.
* **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.25.0 - the invoice list like the old application's, dates as MM-DD-YYYY

* **Invoice / Driver and Invoice / Company lists:** a **Subtotal** column; on every row **View**, **PDF** (opens the invoice with the print window, choose Save as PDF), **Edit** (the lines) and, on driver invoices, **Company invoices** (makes the company invoices of that driver invoice). A **Show totals** panel lists every matching invoice with its total and the grand total.
* **Filters:** **Company** and **Driver** drop-downs (the saved companies and drivers plus every name on an invoice, matching the invoice or any of its lines) and separate **Customer** and **Phone** boxes. The export follows the same filters.
* **Companies:** the search also finds a phone number, and the list has its own **City** column.
* **The company logo shows in the menu** (top left, every page) once one is uploaded in Settings.
* **Dates are shown as MM-DD-YYYY** (11-22-2026), like the old application, everywhere in the program. Date boxes in forms are unchanged; imports still read many date styles. Invoice delete stays "Void" (the number is never reused).
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.24.0 - Invoice / Driver and Invoice / Company pages, typed invoices, edit lines

* **Two menu entries replace "Invoices":** **Invoice / Driver** (driver invoices, DI) and **Invoice / Company** (company invoices, CI), like the old application. The list of all invoices is still reachable (the dashboard's "All invoices" link and the export).
* **New invoice:** type a driver or company invoice by hand (job #, company or driver of the line, customer, phone, from, to, CF, rate, Bal. Due, remarks; Labor, Pads, Paid; remarks). Add or remove lines with buttons; the totals are shown as you type. **The server works the fee (CF x Rate), the subtotal and the total out again**; a figure sent by the browser is ignored. Up to 60 lines; amounts may be negative.
* **Edit lines:** every saved invoice that is not voided has an **Edit lines** button: change, add or remove lines and the amounts. The invoice keeps its number and its paid status; company invoices already made from it are not changed. A line keeps its link to a job only if that job was already on the invoice. Voided invoices cannot be changed.
* **Invoice search** now also finds a customer, a phone number or a job number inside the lines.
* Needs the existing `invoices.manage` permission (Staff cannot). Every new or changed invoice is in the audit log. No migration.
* **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.23.1 - no company name beside the logo

* **When a logo is uploaded, the printed header (statement and invoice) shows the logo and the address, DOT, MC and phone lines, but not the company name text** (the logo carries the name). With no logo, the company name is printed as before. The Company name setting is still required: it is used in the menu, page titles and the sign-in page.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.23.0 - upload the company logo in Settings

* **Settings now has a "Company logo" box:** upload a PNG or JPG (under 1 MB) and it prints at the top of every Carrier / Driver Statement and saved invoice. Replace it by uploading again; **Remove logo** takes it away. No file manager or server access is needed.
* The picture is checked by what it really is (not by its name), SVG is refused, and it is re-drawn as a clean PNG when the server has GD. It is kept in `storage/branding/` (outside the web root), so `git pull` never removes it, and it is shown only to signed-in users. Only people with the **settings.manage** permission can change it; each change is in the audit log.
* The older way (the file `public/assets/img/company-logo.png`) still works when nothing has been uploaded.
* No migration, no new permission. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.22.0 - final review: documents, safety nets and two small fixes

* **Documents brought up to date** for everything built since version 1.4: the user guide (Stage, Carrier Statement, Invoices, Companies, Drivers, the calendar, the top buttons), the administrator guide (new settings, permissions, "After pulling a new version", Companies / Drivers / Invoices), the UAT checklist (new sections I - P and questions 9 - 15 for the client to confirm), the permission matrix (regenerated), the test plan, the requirements traceability (R40 - R49), the security review (a review of versions 1.5 - 1.22), the handover (what was added, decisions to confirm, the release routine, the old application's folder), the README, and a **backup and restore drill** in `docs/operations.md`.
* **New safety net in the tests:** every POST route of the registered route table must refuse a forged CSRF token and change nothing; no data-changing route may answer GET; Staff are refused every money and administration page.
* **Search terms in Companies, Drivers and Invoices no longer act as wildcards:** a `%` or `_` typed in the search box matched everything before (harmless, no injection). They now behave like the job search.
* **The import command checks its arguments** (old database name, user, host and port) before they go into a connection string.
* **The root `.htaccess` also refuses the folder `Old_Application_source_code/`** (the client's old source, kept for reference), as defence in depth; the document root should still be `public/`.
* No migration, no new permission. **Upgrade:** `git pull origin main`, `php cli/verify.php`, then Ctrl+F5.

## 1.21.0 - invoices on the dashboard, and invoice export (phase 4)

* **The dashboard has an Invoices box** (for people who may see invoices): per kind, **how many are open, how much is not settled yet, and how many were paid in the last 30 days**, and the **five latest invoices** (number, date, driver / carrier / company, total, Open or Paid). The two kinds (driver invoices and company invoices) are **kept apart on purpose**: they can hold the same jobs, so adding them together would count those jobs twice.
* **The Invoices list adds the two kinds apart too** when no type is chosen ("Driver Invoices (not voided): ..., still open ..." and the same for company invoices).
* **Export from the Invoices list** (buttons shown when there is something to export, and only to people who also hold the export permission, because it is money data): **Invoices CSV** (one row per invoice: number, kind, status, date, paid date, carrier, driver, company, jobs, CF, Bal. Due total, CF Pay total, Labor, Pads, Paid / adjustment, total due, who owes whom, made from, remarks), **Lines CSV** (one row per job line) and **Everything (ZIP)** (invoices, lines, companies and drivers, like the old application's export). The export follows the list's filters (search, status, type, dates).
* Amounts are plain numbers (a negative stays a number); text that starts like a spreadsheet formula gets an apostrophe; the files have the BOM Excel needs; every export is audited.
* `php cli/verify.php` also checks the dashboard figures and the export queries. No migration, no new permission. **Upgrade:** `git pull origin main`, `php cli/verify.php`, then Ctrl+F5.

## 1.20.0 - bring in the old application's data (phase 3)

* **New command `php cli/import-old.php`** brings the data of the client's old application (the "Invoice Manager") into this software: **companies**, **drivers**, **driver invoices (DI-n)** and **company invoices (CI-n)**, with the **same numbers** they had (DI-295 stays DI-295; the next new invoice continues after the highest number).
* **Two sources:** the old application's own **Export ZIP** (no database access needed; that export has no Labor, Pads, Paid, paid date, remarks or customer phone, so those three amounts come in as one "Paid / adjustment" and every total stays the same), or the **old database** itself (complete: Labor, Pads, Paid, the paid date, remarks, customer phones, creation time, and which driver invoice a company invoice was made from).
* **A dry run is the default** (it writes nothing and reports the counts and the warnings); `--apply` really imports, all-or-nothing, and it is **safe to run again** (anything already there is skipped). A total that differs from the old one, a missing date, an invalid company / driver field or a rate with more than 2 decimals is reported.
* **Every line is linked to the job with the same Job #** when exactly one such job exists, so the jobs show "On DI-295" on the statement and are not billed again by accident. An Original Bal. is kept in the line's remarks. The old users and passwords are never imported.
* No migration, no new permission. **Use:** see "Importing the data of the old application" in `docs/operations.md`. **Upgrade:** `git pull origin main`, then `php cli/verify.php`.

## 1.19.0 - drivers (phase 2)

* **New menu item Drivers (Jobs group).** A driver has a name, a **phone** and a **licence number** (only the name is required). **A driver is the same as a job's Driver name**, matched by name ignoring letter case, so the jobs you already have need no change, and a driver with no record simply has no details.
* **The Drivers page** lists them with how many jobs carry each name, has a search (name, phone or licence), and lists the **driver names that are on jobs but have no details yet**, each with an "Add details" button that opens the form with the name filled in. Renaming a driver can change the Driver name on its jobs too (a ticked box says how many); removing a driver only removes its details.
* **Picking a driver fills in the phone.** In the **Move to Stage** dialog and on the job's Carrier box the Driver name offers the known drivers; choosing one fills the Driver phone when that box is empty.
* **The licence is printed:** a driver statement shows **License** (and the phone from the driver's record when the jobs have none), and a **saved invoice keeps a copy** of the licence taken when it was saved (and the generated company invoices copy it), so changing a licence later never changes an invoice already given out.
* **New permission `drivers.manage`** (Admin and Manager hold it by default). **Migration 024** adds the `drivers` table and one column on invoices.
* **Upgrade:** `git pull origin main`, `php cli/migrate.php`, `php cli/seed.php`, `php cli/sync-roles.php --apply`, `php cli/verify.php`, then Ctrl+F5 and log out / in.

## 1.18.0 - companies (phase 1)

* **New menu item Companies (Jobs group).** A company has a name, address, city, phone, **DOT number** and **MC number** (all but the name optional). **A company is the same as a job's Broker**: they are matched by name, ignoring letter case, so nothing changes on the jobs you already have, and a broker with no record here simply has no details.
* **The Companies page** lists the companies with how many jobs carry each name, has a search (name, city, address, DOT or MC), and lists the **brokers that are on jobs but have no details yet**, each with an "Add details" button that opens the form with the name filled in.
* **Renaming:** changing a company's name can change the Broker on its jobs too (a box, ticked by default, says how many). Removing a company only removes its details; its jobs and invoices keep the broker name.
* **The details are printed:** a company statement shows the company's address, DOT / MC and phone under its name, and a **company invoice (CI)** shows them too. They are **copied onto the invoice when it is saved**, so changing an address later never changes an invoice that was already given out.
* **The Broker box on the job form** now also offers the companies you added (each name once).
* **New permission `companies.manage`** (Admin and Manager hold it by default). **Migration 023** adds the `companies` table and one column on invoices.
* **Upgrade:** `git pull origin main`, `php cli/migrate.php`, `php cli/seed.php`, `php cli/sync-roles.php --apply`, `php cli/verify.php`, then Ctrl+F5 and log out / in.

## 1.17.1 - polish and a safer check (stabilise)

* **Amounts no longer break across two lines** in the statement and invoice tables on a phone ("$2,500.0" / "0"). The table now scrolls inside its box instead.
* **Header wording:** `Total due: $5,200.00 — Carrier owes company (not final)` instead of brackets inside brackets with the amount twice.
* **The "Paid" box on the statement and on a saved invoice is now "Paid / adjustment"**, with the explanation: a plus adds to Total Due; money that was already paid is typed as a minus (-100), which takes it off. (The sums are unchanged.)
* **`php cli/verify.php` and `php cli/doctor.php` now also check the statement and the invoices:** the two invoice tables with all their columns, and every statement / invoice / search query, against the real database. Run `php cli/verify.php` after upgrading and paste the output if a line says FAIL.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5, then `php cli/verify.php`.

## 1.17.0 - company invoices (invoice phase 4b)

* **Company invoices (CI-1, CI-2, ...).** On the Carrier Statement, choose just a **Company** (the job's broker) and the "Save as an invoice" box makes a **company invoice**. The hishab is the same as a driver invoice (Bal. Due total - CF Pay total - Labor - Pads + Paid). A statement with a carrier or a driver is still saved as a driver invoice (DI), the company then only narrows it down.
* **Generate company invoices from a driver invoice.** On a driver invoice (DI) there is a "Generate company invoices" button: it splits the jobs saved on that invoice by company and makes one company invoice for each, from the **saved lines** (the jobs are not read again). Remarks, date and carrier are copied; **Labor, Pads and Paid start at 0 on each company invoice** (copying them to every one would count the same cost several times) and can be changed on the invoice. Jobs with no company are left out and the page says how many. A generated company invoice says "Made from DI-3", and the driver invoice lists its company invoices.
* **It cannot be done twice by accident:** while any company invoice made from a driver invoice is open (not voided), generating again is refused; void them first to make them again (with new numbers).
* **A job can be on one open driver invoice and one open company invoice** (they are different documents), but not on two of the same kind. The statement marks a job with every number it is on ("On DI-1, CI-1").
* The Invoices list has a **Type filter** (Driver Invoice / Company Invoice) and a Type column; searching "CI-3" or a company name works.
* **Migration 022** adds one column (`source_invoice_id`). **Upgrade:** `git pull origin main`, `php cli/migrate.php`, `php cli/doctor.php`, then Ctrl+F5. No new permissions.

## 1.16.0 - saved invoices (invoice phase 4a)

* **A Carrier Statement can now be saved as a numbered invoice (DI-1, DI-2, ...).** Under the statement table there is a "Save as an invoice" box (for a carrier or a driver; an invoice for a whole company comes next). It keeps the statement exactly as it is that day: each job with its CF, rate, CF Pay, balance, carrier, driver and remarks, plus the Labor, Pads and Paid you typed, and the total. **Editing a job later never changes a saved invoice.**
* **A job is on one open invoice at a time.** The statement marks jobs that are already on an invoice ("On DI-3"). Saving leaves those out unless you tick "Also include jobs already on an invoice", so a job cannot be billed twice by accident. A statement with a job that has no rate or no A-CF cannot be saved (enter them on the job first), because an invoice must not hold an unknown CF Pay.
* **New menu item Invoices:** the list (search by number, carrier, driver or company; filter Open / Paid / Void and dates; totals of what is shown and what is still open), and each invoice as a printable page with the company header, the lines, the summary, who owes whom, Remarks and Signature.
* **On an invoice:** change the date, remarks, Labor, Pads and Paid (the total is worked out again; the saved jobs stay as they were), **mark it paid** on a date (and back to not paid), or **void** it with a reason (it stays on file, its number is never used again, and its jobs can be invoiced again). A paid invoice must be marked not paid before it can be voided.
* **Two new permissions:** `invoices.view` and `invoices.manage` (Admin and Manager hold both by default). **Migration 021** adds two tables (`invoices`, `invoice_lines`); no existing data is touched.
* **Upgrade:** `git pull origin main`, `php cli/migrate.php`, `php cli/seed.php`, `php cli/sync-roles.php --apply` (gives Manager the two new permissions), `php cli/doctor.php`, then Ctrl+F5.

## 1.15.1 - the statement says who owes whom

* **A line under TOTAL DUE now says who pays whom:** "Carrier owes company $25.74" when Total Due is positive, "Company owes carrier $3,251.22" when it is negative (shown without the minus), and "Settled, nothing due" at zero. It also appears next to the total in the header and in the CSV.
* When a job on the statement has no rate or no A-CF, the line ends with "(not final)".
* No hishab changed. No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.15.0 - Labor, Pads and Paid on the statement (print phase 3)

* **Three optional boxes on the Carrier Statement: Labor cost, Pads and Paid** (all default to 0, nothing is stored). **Total Due = Subtotal - CF Pay - Labor - Pads + Paid**, the same as the old application. A minus sign is allowed: a negative Paid (like -100) takes money off Total Due.
* A line for each appears in the summary box only when it is not 0, so a statement without them looks exactly as before. The CSV has the same lines and the new Total Due, and the CSV link keeps what was typed.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.14.0 - a statement by company (print phase 2)

* **New "Company" choice on the Carrier Statement.** The company is the job's **Broker**. Pick a company alone (a "Company Statement" with every carrier and driver that took its jobs) or together with a carrier and/or a driver. The hishab is the same: Bal. Due total minus CF Pay total.
* When the statement does not name both a carrier and a driver, each row has a **Carrier / Driver** column saying who took the job.
* The header names the company ("Company: Prime") and the CSV has three new columns at the end: Company, Carrier, Driver.
* Choosing a carrier, a driver or a company is now enough (at least one). Carrier, driver and company are matched ignoring letter case.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.13.0 - a printable statement (print phase 1)

* **The Carrier Statement now has a proper header**: the company name and (when filled in) its address, DOT and MC number and phone on the left; on the right the title ("Driver Statement" when a driver is chosen, else "Carrier Statement"), the driver or carrier, the driver's phone (taken from the jobs), the date and the period. Below the table there is a **Remarks** and **Signature** line. The filter box and buttons are left out when printing.
* **New "Company details on printed statements" box in Settings:** Address, Phone, DOT number and MC number, all optional (an empty line is not printed).
* **Logo:** put your logo file at `public/assets/img/company-logo.png` and the header shows it; without the file nothing changes.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5. Then fill in the company details in Settings and use the Print button.

## 1.12.1 - the Carrier Statement uses each job's own rate (rate phase 2)

* **The statement no longer asks for one rate.** Each row shows the job's own **carrier rate**, and **CF Pay = that rate x the job's actual CF**. Two jobs of one carrier can have different rates. Total Due is still the Bal. Due total minus the CF Pay total.
* A job with **no rate** or **no actual CF** shows a dash for CF Pay and counts $0; a yellow notice says how many jobs lack a rate and how many lack an A-CF, and that Total Due is not final until they are entered on the job.
* The CSV has the per-row rate. The rate is typed on the job (Edit > Cargo & money > Carrier rate).
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.12.0 - a carrier rate on each job (rate phase 1)

* **New field "Carrier rate (per CF)" on every job**, in the Cargo & money box of the job form and on the job page (only for people who may see money). It is the rate paid to the carrier, in dollars per cubic foot, like 2.50, set separately on each job. Empty means no rate yet. This phase only stores it; the Carrier Statement uses it in the next version.
* **Migration 020** adds one column (`carrier_rate`); existing jobs get no rate. **Upgrade:** `git pull origin main`, `php cli/migrate.php`, `php cli/doctor.php`, then Ctrl+F5.

## 1.11.1 - wording

* The help text under Carriers in Settings now says a carrier is needed to move a job to Stage (or straight to In Transit). No other change, no migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.11.0 - the Stage step and the carrier statement

* **New step "Stage" between Booked and In Transit** (Jobs > Stage, with its own tab and count). A booked job's button now says **Move to Stage**; a staged job has **Move to In Transit**. A job can still go straight from Booked to In Transit.
* **Carrier and driver are chosen when the job is staged** (the carrier list from Settings; the driver name and phone are optional). Moving a staged job to In Transit is then one click and keeps them; the loaded date is saved when it goes In Transit. A staged job that has no carrier (staged before the list had names) is asked for one at In Transit. While the carrier list is empty both moves stay one click.
* A staged job can go Back to Booked (the carrier is cleared, kept in the history), be put on hold or be cancelled. It cannot be marked Delivered without going In Transit first. It still counts in Booked Jobs and its storage fee keeps running. It is in no other section (Ready, More Than 30 Days, Future) while staged, like a job in transit.
* **New page Jobs > Carrier Statement** (for people who may see money). Choose a carrier and/or a driver, type the **rate per CF**, and optionally dates (empty = every job). It lists that person's jobs in Stage, In Transit and Delivered: Job #, Status, Customer, Phone, From, To, **A-CF**, Rate, **CF Pay** (= rate x actual CF), **Bal. Due**, Remarks, with totals, then **Subtotal** (Bal. Due total) - **CF Pay** = **TOTAL DUE**. Print and Download CSV (CSV needs the export permission). Nothing is stored: the rate is only typed on the page.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.10.0 - Driver Tracking and Job Tracking buttons

* **Two orange buttons at the very top of every page** (above the page title): **Driver Tracking** (https://app.bhrelocationinc.com/) and **Job Tracking**. Both open in the same tab. Not shown on the login page or when printing.
* **The two addresses are in Settings** ("Tracking buttons"). Leave one empty to hide that button. Only http / https addresses are accepted.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.9.0 - a carrier from a fixed list when a job goes In Transit (calendar phase 4)

* **New "Carriers" box on the Settings page:** one carrier per line (a foreman can be listed too).
* **Once the list has names, moving a job to In Transit needs a carrier from it.** Moving a job (from its page, or the "In Transit" button in a list, which now opens the job's dialog) asks for the **carrier** (required drop-down) and the **driver's name and phone** (optional). Today's date is still saved as the loaded date. The carrier and driver show in the job's history, its page and the In Transit list.
* **While the list is empty nothing changes:** Move to In Transit stays one click, so this update changes nothing until carriers are added in Settings.
* On an In Transit job the Carrier on the edit form is a drop-down of the list (a carrier the job already has stays choosable). Changing it to a name that is not on the list is refused. Jobs already In Transit without a carrier keep working.
* Hold, Cancel, Delivered and reopening a delivered job do not ask for a carrier. Renaming a carrier in Settings does not rename it on existing jobs.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5. Then add the carriers in Settings.

## 1.8.2 - second pickups on the calendar (calendar phase 3)

* **A trip entry with the activity "Pickup" on a later day now shows on the pickup calendar** as a second pickup: a dashed card with a "2nd pickup" label on that day, beside the job's normal pickup. Only booked jobs, only dates after today; an entry on the job's own pickup day, a delivery entry, an entry on a deleted trip, or a job on hold, in transit or delivered does not add one. The title adds "+ N second pickups" and the Future Jobs count is unchanged. The calendar knows a second pickup only when staff enter it on a trip.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.8.1 - the pickup calendar (calendar phase 2)

* **New page Jobs > Calendar** (a Calendar button next to the section tabs): a month grid with the **Future Jobs** on their pickup day, like the client's reference. Each job shows its number (a link), pickup time, customer, route, miles and cubic feet, foreman, balance (only for people who may see money) and its ticked checks (Confirmed, E-Signed, Job Docs, Bill of Lading). A day shows how many pickups it has, and today is highlighted.
* **Previous Month / Today / Next Month** buttons, a **Foreman filter** (any, none, or one foreman) and the month's count in the title ("Future Jobs (Pick-up): 8"), which equals the jobs in the Future Jobs list for that month.
* Only Future Jobs: not on hold, cancelled, in transit or delivered, and no job without a pickup date. No pickup limit per day. On a phone the grid becomes a list of the days that have jobs.
* No migration. Second pickups from trip entries come in the next version.
* **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.8.0 - pickup time, miles and four checks on a job (calendar, phase 1)

* **New boxes on New Job / Edit Job, in the Route & dates section:** **Pickup time** (free text, like 08-10AM), **Miles** (a number you type; nothing is calculated) and four ticks: **Confirmed, E-Signed, Job Docs, Bill of Lading**. They show on the job page and in the audit log. Pickup Time and Miles are also optional columns in the CSV import and export. The Jobs list has no new columns.
* Preparation for the pickup calendar (next version): the calendar will show these on each job.
* Migration **019** adds six empty columns to `jobs` (existing jobs are untouched, nothing ticked).
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (019), `php cli/doctor.php`, `php cli/verify.php`, then Ctrl+F5.

## 1.7.1 - the Jobs list fits a 1650 px screen; a job is counted once; Overdue matches its list

* **The Jobs lists fit on a Windows screen at 115 to 125% scaling (about 1650 px wide) with the menu shown.** The job's status badge now sits under the Job #, the quick button reads "In Transit" / "Delivered" (the full wording is in its tooltip and the confirmation), and the actions column is narrower. Before, Balance due and Status were pushed off the right edge.
* **A job is counted once however many daily entries it has.** Trips list, Trip Details ("Jobs on this trip (1, 3 entries)"), the foreman report (new **Entries** column, also in its CSV) and the dashboard trip card show jobs and entries separately.
* **The dashboard's Overdue card now matches the list it links to.** "View all overdue" opens Booked Jobs filtered to booked jobs whose 1st available date has passed (new "Overdue only" filter, same count as the card). "Coming up next" lists the booked jobs whose 1st available date is today or later and links to the booked list sorted by that date.
* No migration. **Upgrade:** `git pull origin main`, then Ctrl+F5.

## 1.7.0 - Future Jobs, Booked Jobs, Range and Pads, storage fee payments

* **Two new sections on top and on the dashboard.** **Booked Jobs**: every job that is not delivered yet (booked, in transit, on hold). **Future Jobs**: booked jobs with a **pickup date after today** (a job with no pickup date is not a future job). A future job is no longer listed under Ready for Delivery (Ready is now picked up from 30 days ago up to today), so a job is in one date section only. Both have a tab with a count, a dashboard card, a CSV export and the same columns, sorting and filters as the other lists.
* **Range and Pads** on every job, entered right after Color: New Job / Edit Job, Job details, a "Range / Pads" column in the Jobs lists (each sortable, dash when empty), CSV export and optional import columns. Free text, up to 60 characters. Migration **017**.
* **Storage fee payments.** For customers who pay the storage fee every month: the Job page has a "Storage fee payments" box (needs permission to edit money) to record an amount, a date and a note. The fee **still due** is the fee minus what was paid, shown on the job, in the Jobs lists (with "paid $x"), in sorting and in the dashboard total. A payment can be at most what is due; a mistaken one can be removed (the amount becomes due again). Recording and removing are audited. Migration **018**. The CSV export still carries the assessed fee.
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (017, 018), `php cli/doctor.php`, `php cli/verify.php`, then hard-refresh the browser (Ctrl+F5).

## 1.6.6 - Jobs lists: labelled two-line rows, and a button to hide the menu

* **The Jobs lists have 11 columns plus the buttons, and every field of the job is on screen.** Related fields share a column and every line carries its own small label: Broker / Lot / Color, Pick / 1st available, Route / location, E and A cubic feet, Est / Dep / Grand, BH / Paid, Balance due / fee. Each field keeps its own sort link and shows a dash when empty.
* **A button in the top bar hides or shows the left menu** on a desktop screen (remembered in the browser). With the menu hidden the whole table fits on a 1366 px laptop; on a 1920 px screen it fits with the menu shown.
* A label and its figure no longer split across two lines in the money cells. No migration.
* **Upgrade:** `git pull origin main`, then hard-refresh the browser (Ctrl+F5) so the new stylesheet loads.

## 1.6.5 - the Jobs lists fit on one screen

* **Related fields are stacked in one column** (21 columns became 14): Job lot / Color, Pickup / 1st available, Route / Job location, E-CF / A-CF, Deposit / Grand total, Total to BH / Paid. Each field in a stacked heading keeps its own sort link, and an empty field still shows a dash.
* **The Jobs tables are set smaller and tighter** (13px text, less padding, headings wrap to two lines), so on a 1920 px screen every column is visible without scrolling. Narrower screens still scroll sideways. No migration.
* **Upgrade:** `git pull origin main`.

## 1.6.4 - every job field is a column in the Jobs lists

* **All Jobs, Ready, More Than 30 Days, In Transit and Delivered now show every field of the job form as a column**, with a dash when nothing is entered: Broker, Job lot, Color, Job location, E-CF, A-CF, and (for people who may see money) E-Total, Deposit, Grand total, Total to BH, Paid, Balance due, Storage fee. Each new column is sortable. The table is wider than a screen now, so it scrolls sideways.
* Negative amounts read **-$799.76** (they were shown as $-799.76).
* The "Balance" heading is now "Balance due". No migration.
* **Upgrade:** `git pull origin main`.

## 1.6.3 - fix: a job with a negative Total to BH or Balance due could not be saved

* The job form calculates Total to BH (Grand total - Deposit) and Balance due (Total to BH - Paid), and either can be negative (a deposit larger than the grand total, a customer who paid more than they owe). The amount check refused the minus sign, so saving failed with "must be an amount such as 1200". The two calculated boxes are now never validated or trusted from the form: the server calculates them from Grand total, Deposit and Paid. A negative balance typed by hand with nothing to calculate from is still refused. No migration.
* **Upgrade:** `git pull origin main`.

## 1.6.2 - Trip Details: Total to BH from the job, and a full Totals row

* **Total to BH on a trip entry comes from the job's own Total to BH by default** (Grand total - Deposit on the job). A figure typed on the entry wins. Shown on Trip Details and in the trip CSV, only to people who may see job money. No migration.
* **The Totals row now adds every money column:** Addio, Total to BH, BH (amounts only; a note such as "cash" is not added), Foreman, and each expense column. **"Total expenses" is unchanged** (the six expense columns).
* **Upgrade:** `git pull origin main`.

## 1.6.1 - the client's money rules on a job

* **Total to BH = Grand total - Deposit** and **Balance due = Total to BH - Paid**, always calculated (a blank amount counts as 0), live in the New Job / Edit Job form, on every save and on import. Both boxes are read-only; "BH total" is now labelled "Total to BH". A job paid more than it owes shows a negative balance (a credit). With no Grand total and no Deposit a typed Total to BH is kept. No migration. Existing jobs keep their stored figures until they are saved again.
* **Upgrade:** `git pull origin main`.

## 1.6.0 - Broker on every job; sheet formulas; Foreman as an amount

* **Broker** on the New Job / Edit Job form (free text with suggestions from the brokers already used), on Job details, as a **sortable column in every Jobs list**, a **Broker filter**, in search, in the CSV export and as an optional Import column. The same broker can be on any number of jobs. Migration **016** adds an empty `jobs.broker` column and an index; existing jobs are untouched.
* **Trip entries:** the Foreman column is an amount (number box); Broker, Grand, Job Beg and Depo are no longer shown on trip screens or in the trip CSV (stored values are kept); Addio and Total to BH are typed amounts. When Grand / Job Beg / Depo are supplied through a form post, the sheet formulas apply on every save (Addio = Grand - Job Beg; Total to BH = Job Beg - Depo + Addio).
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (013 to 016), `php cli/doctor.php`, `php cli/verify.php`.

## 1.5.0 - daily entries with sheet fields (client requirements, complete)

* **Daily entry form on Trip Details** ("Add daily entry"): Job #, Date, Activity, Foreman, From, To, the sheet fields and expenses in one step. An entry never creates a job.
* **One entry per job per day.** The same Job # and the same date in one trip is refused with a clear message (edit that day's entry instead); other dates are allowed. Entries without a date are never defaulted and never counted as a repeat. A future need for several entries on one day is a switch, `TRIP_SAME_DAY_ENTRIES=true` in `.env`; there is no database unique key on trip entries.
* **Closing-sheet fields** (from the client's Forman_Closing.xlsx): **Broker**, Grand, **Job Beg** (an amount), Depo, Addio, Total to BH and **Foreman pay** (the amount paid to the foreman, the sheet's "Forman" column) on each entry. Money fields need trips.financials. The sheet's own formulas fill an **empty** cell only: Addio = Grand - Job Beg; Total to BH = Job Beg - Depo + Addio (a typed figure is never overwritten). Trip Details also shows "All expenses as on the closing sheet" (Diesel + Hotels + Helpers + MISC) and the Foreman-pay total next to the existing six-column total.
* **Not built (needs the client):** day-off/storage rows with no job, the carry-over from the last trip, "days of work" rate and the closing balances, and whether the sheet's Extra (15% of Addio) replaces our Extra expense.
* Labels Helpers, MISC, Remarks; trip table/CSV order keeps BH then Foreman after the sheet fields.
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (013, 014, 015), `php cli/doctor.php`, `php cli/verify.php`.

## 1.4.4 - a new Job and a daily entry are two different things (client clarification)

* **New Job: the Job Number is unique, always.** A second job with the same Job # can never be created, in any letter case (`se1` and `SE1` are the same number), including a number that belongs to a deleted job in the Trash. The error is now clear: it names the number, says a Job # can only be used for one job, and tells the user to **add an entry to the job's trip** instead (for a deleted job: that it is in the Trash and can be restored). The database also refuses it on its own.
* **Trip daily entries never create a job.** An entry needs an existing Job #; an unknown number is refused with "a trip entry never creates a job, create the job first". The same existing job can have any number of entries on different dates, **each with its own expenses**, and **all of them are in the Trip's total** (trip page, trip list, foreman report, dashboard and CSV all agree). The Jobs list still shows the job once.
* **New Job form unchanged in fields and order** (Job #, Customer first name, Trip, Foreman, Color, Customer phone, From, To, Job location, Pickup date, 1st available date). **Choosing a Trip now fills in the Foreman on the form itself** (it used to be applied only when saving); the server applies the same rule when saving.
* **Upgrade:** `git pull origin main`, `php cli/doctor.php`. No migration.

## 1.4.3 - the same job number as many times as needed on a trip

* **A job number can be used on a trip as many times as the client likes**, with or without a date and an activity. The previous release refused the second row when nothing distinguished it (the job's pickup date was filled in for both), which is what the client hit. **Nothing is refused any more.**
* Instead, if entries look exactly alike (same job, date and activity), the trip is saved and a **note** appears: *"Job X appears 3 times on 2026-10-14 with no activity. Check that this is what you meant."* The **Add job** box behaves the same (*"was added again ... Check that this is what you meant"*).
* The job page's "Add to a trip" still adds a job to the trip once (it is an assignment, not an entry).
* **Upgrade:** `git pull origin main`, `php cli/doctor.php`. No migration.

## 1.4.2 - trip entries: Activity, From / To, Foreman; the same job on several dates (client feedback)

* **"Collected by" is gone** from the trip form, trip page, trip list and export (the client does not need it). The Foreman of the trip stays. The old values are kept in the database, untouched.
* **Each trip entry now has: Job #, Date, Activity (Pickup / Delivery / Other), From, To, BH, Foreman**, then the expenses and a remark. BH and Foreman follow each other as in the client's spreadsheet. From and To default to the job's own places and can be changed per entry (a delivery runs from the warehouse); Foreman defaults to the trip's foreman and can be another.
* **The same job can be on a trip more than once**, for example *Pickup on 30 October* and *Delivery on 31 October*. No new Job record or Job Number is needed, and Job Numbers stay unique in the Jobs table. **Only the exact same job + date + activity is refused** (message names the date and activity).
* The **Add job** box on the trip page also takes a date and an activity, so a second entry can be added later. The job page's "Add to a trip" still adds a job once.
* Trip Details shows every entry with Date, Activity, From, To, BH and Foreman; the CSV export has one line per entry with Activity, To and Foreman (right after BH).
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (014 adds three columns to the trip rows and fills them from data already there; nothing is changed or removed), `php cli/doctor.php`.

## 1.4.1 - create the trip first, assign jobs later (client follow-up)

* **A trip no longer needs a job.** The client creates the trip first (number, foreman, dates, collected by), then creates jobs and chooses that trip on the New Job form. Job Number is still required on the job.
* **Add job box on the trip page:** type a job number and **Add job**; the job joins the trip and gets its foreman. An empty trip says "No jobs on this trip yet". Jobs can still be put on a trip from the job form, the job page's "Add to a trip", the trip form or an import.
* **Empty trips everywhere:** they appear in the trip list (0 jobs), the foreman report (0 jobs, 0.00 expenses), the dashboard figure, and as one line (empty job columns) in the trip CSV export.
* Saving the trip form with every row removed leaves an empty trip; the jobs lose the assignment and keep their foreman.
* **Upgrade:** `git pull origin main`, `php cli/doctor.php`. No migration.

## 1.4.0 - "Keep me signed in" on the sign-in page

* **A checkbox on the sign-in page: "Keep me signed in on this device"** (for 14 days, or until you sign out), so administrators and staff do not have to type their password again every time the session times out or the browser is closed. Tick it only on your own computer or phone.
* **How it works, and why it is safe enough:** the browser keeps a random cookie (HttpOnly, SameSite=Lax, Secure over HTTPS); the database keeps only a **hash** of its secret, so a copy of the table cannot sign anyone in. A remembered sign-in is refused, and removed, when it has expired (fixed 14 days from the day it was ticked; using it does not extend it), the secret is wrong, the account is deactivated, locked or gone, or the user's **password has changed since**. Signing out ends it for that browser. The ordinary 30-minute idle timeout still applies to a session; a remembered browser simply gets a new session without asking.
* **My Account -> Devices:** shows how many devices are remembered and has **Forget all devices**. Changing the password on My Account forgets every device. A user keeps at most 10 remembered browsers. Everything is in the audit log (kept signed in, forgot devices, refused a cookie).
* **Switch it off:** `REMEMBER_ME_DAYS=0` in `.env` removes the checkbox and stops existing cookies from working (1-90 days otherwise; the default is 14).
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (013 adds the `remember_tokens` table), `php cli/doctor.php`. Until migrated, the checkbox is simply not shown and signing in works as before.

## 1.3.5 - `php cli/verify.php`: a read-only check of a real deployment (client follow-up, phase 5)

* **New command `php cli/verify.php`.** It runs every job, trip and foreman query the application uses (all five job lists, the new Foreman and Trip filters and sorting, the dashboard, trip list and search, trip pick lists, the foreman report, the trip export, the foremen page) against the real database, and checks the tables and columns the newer features need. This proves the queries work on the real database engine (MariaDB on cPanel); the automated tests only run on SQLite. It also reports the code version and commit, the database version, the settings that decide what people see (counting the 30 days from the pickup date, monthly storage fee), the storage fee rate, the data counts and any inconsistency (a job assigned to a deleted trip, a foreman that does not match the trip's, booked jobs with no pickup date).
* It never writes anything (tested: no job, trip, audit entry or timestamp changes). Exit code 1 only when something is broken; a warning is a hint.
* **Upgrade:** `git pull origin main`, then `php cli/verify.php`. No migration.

## 1.3.4 - customer phone on trips; phone-width checks (client follow-up, phase 4)

* **The customer's phone number now shows on the trip page** (tap-to-call, under the customer's name) and is a **Customer Phone** column in the trip CSV export, for people who may see jobs (`jobs.view`). It is the job's current number, so a correction shows on the trip at once. Without `jobs.view` the number is removed before any page or export sees it.
* **Phone-width test:** a new browser check opens 17 pages (dashboard, all five job lists, job form and details, trip list, form, details and report, foremen, storage fee settings) at 375 px and fails if any scrolls sideways, if the row buttons do not fit, or if a trip table is not inside its scroll container.
* Nothing needs migrating: **upload the code and run `php cli/doctor.php`**.

## 1.3.3 - Foreman / trip on the job lists (client follow-up, phase 3)

* **All five job lists have a "Foreman / trip" column** (the foreman's name and, under it, the trip number, linked to the trip for people who may view trips). Click the heading to sort.
* **New filters** under *More filters*: **Foreman** (any, a foreman, or "No foreman assigned") and **Trip number** (part of a number is enough). They combine with the search box, the other filters and every section, are kept by the sort links and paging, and the **export follows them**.
* The search box also finds a job by its foreman or trip number.
* Nothing needs migrating: **upload the code and run `php cli/doctor.php`**.

## 1.3.2 - a foreman and a trip number on every job (client follow-up, phase 2)

* **Every job can be assigned to a Foreman and a Trip.** Add/Edit Job has a *Trip* and a *Foreman* choice; Job Details shows both (the trip number links to the trip). A job assigned to a trip appears on that trip, and a trip brings its own foreman.
* **Kept in step with the trip pages:** a job added to a trip (trip form, "Add to a trip", import) is assigned to it; a job taken off a trip loses the assignment; changing a trip's foreman updates the jobs on it; deleting a trip clears the trip on its jobs (they keep their foreman). A job already assigned to a newer trip is never taken over by re-saving an older one. Rows on a trip, and their expenses, are never deleted by any of this.
* **Search and export:** the job list search finds a job by its foreman or trip number; every export and the import template have *Foreman* and *Trip Number* columns. The import checks them: the foreman must be on the Foremen page, the trip must exist, and a Foreman that is not the trip's foreman is refused.
* **Permission:** assigning needs `trips.manage` (Admin; Manager by default). Everyone who can see jobs sees the foreman and trip number; people without `trips.manage` see them as text, and a forged value in their request is ignored.
* **Existing data:** migration 012 turns every foreman name typed on a job (version 1.1.4) into a foreman on the Foremen page and links the job to it; a job already on a trip gets its newest live trip and that trip's foreman. The old text column is kept untouched. No trip row or expense changes.
* List columns and filters for Foreman and Trip come in the next phase.
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (012), `php cli/seed.php`, `php cli/doctor.php`.

## 1.3.1 - the updates are visible: version in the footer, defaults, role sync

* **The footer shows the version** of the code that is running (and, to administrators, the commit it was deployed from). `php cli/doctor.php` prints the same, so it is easy to see what a server is really running.
* **Default roles now get permissions added by newer versions.** Roles were created once and never changed afterwards, so a Manager created before the trip module could not see Trips, Foremen, the storage fee page or the CSV export, which looks exactly like "the update is missing". `php cli/doctor.php` now warns when a default role lacks permissions, and `php cli/sync-roles.php --apply` grants exactly the missing defaults (it only adds, never removes).
* **The client's two rules are now the default:** the 30-day rule counts from the **Pickup Date** (a job without one uses its 1st available date) and the storage fee is charged **every month**. Migration 011 moves settings that still hold the old defaults (1st available date / once); a value chosen on purpose (for example the loaded date) is kept. Nothing on any job changes.
* **Upgrade:** `git pull origin main`, `php cli/migrate.php` (011), `php cli/seed.php`, `php cli/sync-roles.php` (look) then `php cli/sync-roles.php --apply`, `php cli/doctor.php`.

## 1.3.0 - final pass for the client's change request (roadmap phase 9)

* **Limits for the trip form:** a trip holds at most **60 job rows** (a bigger form would be silently cut off by PHP's default `max_input_vars` of 1000, so it is refused with a message instead), and a request carrying more than 120 rows is refused before any row is checked.
* **Security review of the new module** (`docs/security-review.md`, "Version 1.2 review"): output escaping on every page, SQL injection strings in every search/filter/form field, forged tokens on every new POST route, hidden expenses surviving a save, export permission and CSV formula injection. No defect found; 6 new checks added for the limits.
* **Performance:** `tests/perf.sh` now builds trips too (2,000 trips, about 7,000 job rows at 20,000 jobs) and times the trip list, search, details, report, foremen and CSV export (all well inside their budgets).
* `php cli/seed-demo.php` also creates two demo foremen and three demo trips.
* Handover, test plan and security review brought up to date.
* **Upgrade:** upload the new files and run `php cli/doctor.php`. No migration.

## 1.2.2 - trips connected to jobs and the dashboard (roadmap phase 8)

* **Job Details has a "Foreman trips" card** (for people who may view trips): the trips the job is on, linked, with the foreman and date. People who may manage trips can **add the job to an existing trip** from a drop-down (trips that already carry it are not offered) or start **a new trip with this job** already in the first row. A job added this way gets no expenses; enter them on the trip.
* **Dashboard card "Foreman trips, last 30 days"**: trips, job lines and (with `trips.financials`) the expenses, linking to the foreman report.
* A trip still shows a job that was later deleted, marked "job deleted" and without a dead link. Deleting a job never deletes trip rows.
* Adding a job to a trip counts as a change to the trip, so an edit form opened before it shows the "someone else changed this" warning, and it is audited.
* **Upgrade:** upload the new files and run `php cli/doctor.php`. No migration, no new permission (adding uses `trips.manage`).

## 1.2.1 - foreman report and CSV export of trips (roadmap phase 7)

* **Trips by foreman** report (Trips -> By foreman): one line per foreman with trips, jobs, each of the six expense columns and Total expenses, plus a grand total, for trips beginning in a chosen period (and optionally one foreman). Counts only for users without `trips.financials`.
* **Export CSV** of the trip list you are looking at (same search and filters): one line per job row with the trip details repeated, the client sheet's columns (Trip Number, Foreman, Trip Begins/Ends, Collected By, Job #, Customer Name, Date, From, BH, Diesel ... Extra, Remark). The report exports to CSV too. UTF-8 with BOM for Excel; cells that look like formulas are neutralised; expense columns only for users with `trips.financials`; every export is audited. Up to 50,000 lines.
* New permission **`trips.export`** ("Export trips and the foreman report to CSV"): Admin has it; Manager on a new install. Seeing the report needs only `trips.view`.
* **Upgrade:** upload the new files, then `php cli/seed.php` (adds the permission to Admin) and `php cli/doctor.php`. No migration. On an existing install tick **Export trips and the foreman report to CSV** for Manager under Roles & Permissions.

## 1.2.0 - foreman trips and expenses (roadmap phases 5 and 6)

* **New module: Foremen & Trips.** Add foremen, then record each trip: trip number, foreman, trip begins/ends, collected by, notes, and the **jobs picked up on it**. For each job row: date, BH, **Diesel, Hotels, Helper, Misc, Commission, Extra** and a remark (the sheet's columns). Job rows are matched to real jobs by job number; the customer name and "from" are filled in from the job.
* **Amounts are stored exactly as typed.** The only calculation is the column totals and **Total expenses** (the sum of the six expense columns), done in whole cents (assumption T1). The sheet's Grand Total, BH Total, Paid and Balance stay on the job (they are not repeated on the trip).
* Trip list with search (trip #, foreman, collected by, job # or customer), foreman and date filters, paging; trip page with totals; edit with a "someone else changed this" warning; soft delete. The foremen page shows each foreman's trip count and total expenses. Foremen are deactivated, never deleted.
* **Permissions** (new): `trips.view`, `trips.manage`, `trips.financials` (see/edit the expense amounts), `foremen.manage`. Admin has all four; Manager has all four on a new install; Staff none. Without `trips.financials` nobody sees the amounts, and saving a trip never wipes expenses they cannot see.
* All changes are audited (trip created / updated / deleted, foreman created / updated / activated / deactivated).
* **Upgrade:** upload the new files, then `php cli/migrate.php` (migration 010 adds three tables, nothing existing changes), `php cli/seed.php` (adds the permissions to Admin) and `php cli/doctor.php`. On an existing install tick the four new permissions for Manager under Roles & Permissions.
* Not built yet (roadmap phase 7+): foreman-wise reports and CSV export of trips, trips on the Job Details page.

## 1.1.6 - Storage Fee column in every list; storage fee permission (roadmap phase 4)

* **A-CF and Storage fee columns** are now in All Jobs, Ready for Delivery, More Than 30 Days, In Transit and Delivered (the fee only for users who may see financials). Every export has a Storage Fee column too (same rule).
* New permission **`settings.storage_fee`** ("Change the storage fee rate and rules"): a person with it gets a **Storage Fee** page with only the rate, days, counting basis and month rule, without the rest of Settings. Admin has it; **Manager has it by default on a new install**. Changes are audited and open jobs are re-calculated at once.
* **Upgrade:** upload the new files, then `php cli/seed.php` (adds the permission and gives it to Admin). On an existing install tick **Change the storage fee rate and rules** for Manager under Roles & Permissions if you want managers to have it. No migration.
* The sheet's *Balance Due* column is not added: how it differs from Balance is not defined (assumption M3).

## 1.1.5 - storage fee counted from the pickup date, charged every month (roadmap phase 3)

* **Storage fee = A-CF x rate x months** (client sheet: "A-CF @0.6 after 30 days from the pick up date and times whatever months stay, no prorating"). Month 1 starts on day 31 after the **pickup date**; each further 30 days adds one more month; part of a month counts as a whole month. Example: A-CF 1000 x 0.6 = 600 for days 31-60, 1200 for days 61-90.
* New setting **Charged: every month / once** (default every month). *Once* is the earlier behaviour (a single CF x rate).
* **Counted from** now offers the pickup date (default for new installs; a job with no pickup date uses its 1st available date), the 1st available date, or the loaded date.
* A fee typed by hand on a job (override) is **never** recalculated. A delivered job keeps the months and rate it had on its delivery day.
* **Upgrade:** upload the new files, then `php cli/seed.php` (adds the new setting, default every month) and `php cli/doctor.php`. No migration. **Seeding turns on monthly charging**, so open jobs older than 60 days will show a larger fee after the next daily refresh. If you installed an earlier version, open **Settings** and set *Counted from* to **Pickup date** (a saved setting is never overwritten by seeding).

## 1.1.4 - the client's sheet fields on a job (roadmap phase 2)

* New job fields from the client's spreadsheet: **E-CF** (estimated cubic feet), **E-Total**, **Deposit**, **Grand total**, **BH total**, **Paid**, **Foreman**, **Job lot** and **Color**. The existing CF is now labelled **A-CF** (actual CF); the storage fee is calculated from it.
* The money fields (E-Total, Deposit, Grand total, BH total, Paid) are visible and editable only with the same financial permissions as Balance. E-CF, Foreman, Job lot and Color are ordinary fields.
* **They are stored exactly as typed. No formula is applied** (the sheet's Grand total, BH total and Balance relationships are not confirmed; see assumption M2).
* Add/Edit Job, Job Details, search (foreman, job lot), CSV/Excel export and import all carry the new columns. The import reads the client's own headings (`Forman`, `A-CF`, `E-Total`, `Depo`, ...).
* **Upgrade:** upload the new files, then `php cli/migrate.php` (migration 009 only adds empty columns; nothing existing changes) and `php cli/doctor.php`.

## 1.1.3 - section rule default set back to the 1st available date

* The client's sheet says a job is ready for delivery when its **1st available date** is within 30 days, and that the **storage fee** counts 30 days from the **pickup date**. So the default of *Count the days from* is the **1st available date** again; the Pickup date choice stays available in Settings.
* **If you already ran 1.1.2:** open Settings, set *Count the days from* to **1st available date**, Save. (Seeding never overwrites a saved setting.)
* The storage fee moving to the pickup date, charged per month, comes in the next phase. No migration.

## 1.1.2 - sections count from the Pickup Date (roadmap phase 1)

* **More Than 30 Days is now counted from the Pickup Date.** A booked job picked up more than 30 days ago is in More Than 30 Days; picked up within 30 days (or not picked up yet) is Ready for Delivery. A job with no pickup date uses its 1st available date, and the list says so. Assumption L1.
* New setting **Count the days from** (Pickup date, default / 1st available date). Choosing the 1st available date restores the earlier rule with no data change; switching back and forth only changes how jobs are sorted into sections.
* The storage fee calculation is **not changed in this release** (still counted from the 1st available date by default); it moves to the pickup date in the next phase.
* **Upgrade:** upload the new files, then `php cli/seed.php` (adds the new setting, default Pickup date) and `php cli/doctor.php`. No migration.

## 1.1.1 - overdue jobs go to More Than 30 Days; storage rate in cents

* A booked job whose 1st available date is **more than 30 days in the past** now shows in **More Than 30 Days** (not Ready for Delivery). These are the jobs that carry the automatic storage fee (CF × 0.6 by default). Ready for Delivery = within 30 days either side of today. The dashboard Overdue panel still lists every overdue job. *Interpretation of the client's note, to be confirmed (assumption K1).*
* The storage fee rate can be typed in dollars (`0.6`) or cents (`60c`, `60 cents`, `60¢`) on the Settings page.
* **Upgrade:** upload the new files; no migration. Run `php cli/doctor.php`.

## 1.1.0 - client change request: one-click moves, automatic storage fee, customer phone

* **Move to In Transit** and **Mark as Delivered** are one-click buttons on every list row and on Job Details. Today's date is saved as the **Loaded date** / **Delivery date**. No dialog; a short confirmation guards against stray clicks. Carrier and driver details are now optional.
* **Automatic storage fee = CF × rate** (default 0.6) once a job has waited more than 30 days. Rate, number of days and the date it is counted from are on the Settings page. A fee typed on a job is kept as an override. Delivered jobs keep the fee they had on delivery.
* **Customer phone number** on Add/Edit Job, shown on Job Details and in the lists as a tap-to-call link, searchable, exported and importable.
* Loaded and delivery dates can be corrected under Edit. Lists, exports and imports use them.
* Actions column stays pinned at the right of wide lists so the one-click buttons are always visible; In Transit list compacted.
* **Upgrade:** upload the new files, then `php cli/migrate.php` (migration 008: new columns, back-filled dates, hand-typed storage fees become overrides) and `php cli/seed.php` (adds the three new settings). Optional cron line for `php cli/storage-fees.php`.

## 1.0.1 - sign in with a username

* People now sign in with a **username** instead of an e-mail address. E-mail is optional contact information.
* `create-admin`, `create-user` and `reset-password` take `--username=`.
* **Fresh installs only:** the users table definition changed in place. An existing development database must be re-created.
* Command-line tools print a readable message (and a hint when `.env` is missing or the database settings are wrong) instead of an HTML error page.
* The root `.htaccess` now serves from `public/` on hosts where the document root cannot be changed (cPanel sub-folder), while still refusing every private folder.
* New: `cli/backup.php`, `cli/reset-password.php`, deployment templates, release builder (see 1.0.0 notes for the rest of the handover pack).

## 1.0.0 - first complete release (demo handed to the client)

Built in nine phases; each phase is one commit in the history.

* **Foundation and security:** Core PHP 8.1+ / MySQL / Bootstrap 5.3 (no framework), secure sessions, CSRF protection, Argon2id passwords, sign-in lockout, role-based permissions with deny-by-default routing, strict security headers.
* **Jobs:** create, edit, soft-delete and restore; search, filter and sort; the client's fields.
* **Sections and workflow:** Ready for Delivery / More Than 30 Days computed automatically from the 1st available date (limit configurable, default 30), In Transit, Delivered, dashboard, status workflow with history.
* **Administration:** users, roles and a permission matrix, with least-privilege and last-administrator safeguards.
* **Import and export:** CSV and Excel import with preview, validation, duplicate detection and a problem report; filtered CSV and Excel export.
* **UI polish and accessibility:** responsive layouts, WCAG AA text contrast, keyboard and screen-reader support, print styles.
* **Audit and settings:** read-only audit log, settings page, housekeeping, route audit and environment self-check tools, security review.
* **Testing:** 1,300+ automated checks, scale test, browser walkthrough, UAT pack, requirements traceability.
* **Deployment and handover:** Apache and Nginx configurations, backups, password recovery tool, release builder, operations, administrator and user guides.

Known limits are listed in `docs/handover.md`.
