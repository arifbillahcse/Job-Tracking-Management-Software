# User guide

For everyone who works with jobs. Ask your administrator if you cannot see something described here: your role decides what you see.

## Signing in and out

Tick **Keep me signed in on this device** on the sign-in page to stop typing your password every time (for 14 days, or until you sign out). Only do this on your own computer or phone. **My Account -> Devices** shows how many devices are remembered and lets you forget them all. Changing your password forgets them too.


Open the address you were given, type your **username** and password, press **Sign in**. After a wrong password you can try again; after **5 wrong tries** you must wait about 15 minutes (or ask an administrator to unlock you). If you do nothing for **30 minutes** you are signed out for safety.

**First time:** you will be asked to choose your own password (at least 10 characters; a sentence is easiest to remember). Change it anytime under your name -> **My Account**.

Always sign out on a shared computer: your name (top right) -> **Sign out**.

## The menu

| Item | What it shows |
|---|---|
| **Dashboard** | Counts for each section, overdue jobs, jobs coming up next, recent activity (and money totals, the Invoices box and trip figures if you may see them) |
| **All Jobs** | Every job. Search, filter and sort here. The tabs at the top are the sections: **Booked Jobs** (everything not delivered yet), **Future Jobs** (pickup date today or later), **Ready for Delivery**, **More Than 30 Days**, **Stage**, **In Transit**, **Delivered** and the **Calendar** of pickups |
| **Ready for Delivery** / **More Than 30 Days** | Booked jobs by how long ago they were picked up (or how soon they are available) |
| **Jobs in Storage** | Jobs whose goods are in the warehouse now: booked or on hold, and already picked up (pickup date before today; a job picked up today moves here tomorrow). Longest in storage first. Staged and in-transit jobs are on a truck, so they are not listed. When **Settings -> Count the days from** is **1st available date**, Jobs in Storage lists only picked-up jobs whose 1st available date is **TBA** or **more than 30 days away** (those are also in More Than 30 Days), plus picked-up jobs on hold; a date within 30 days, or one that has passed, is Ready for Delivery, and a job not picked up yet is in Future Jobs only |
| **Stage** | Jobs that are staged with a carrier and driver but are not on the road yet |
| **In Transit** | Jobs on the road, with the loaded date, carrier and driver |
| **Delivered** | Finished jobs |
| **Invoice / Carrier** | (managers and administrators) the saved, numbered carrier invoices (DI-n). **New invoice** types one. (The Carrier Statement and Invoice / Company pages are hidden from the menu since v1.44.0; their old invoices are kept.) |
| **Carriers**, **Drivers** | (managers and administrators) address, DOT and MC of a carrier (one list with the companies); phone and licence of a driver |
| **Import Jobs**, **Trips**, **By Foreman**, **Foremen** | As described below |

The two orange buttons at the very top of every page, **Driver Tracking** and **Job Tracking**, open those websites in the same tab.

On a phone, open the menu with the button at the top left.

## Notice Board

The **Notice Board** at the top of the **Dashboard** shows the company's notices (for example "Warehouse closed on Friday"). Pinned notices come first, then Urgent, Important and Info. An **Urgent** notice is also a red banner at the top of every page; press **Got it** to hide the banner for yourself (the notice stays on the Dashboard, and the banner comes back if the notice is changed). Managers and administrators post notices with **New notice** (or **Administration -> Notices**): a title, an optional message, the priority, an optional **Show until** date (it leaves the board after that day) and **Pin to the top**. **Archive** takes a notice off the board; it is kept under **Archived** and can be restored. Nothing is deleted, and every change is in the Audit Log.

## Finding a job

Type part of a **job number, customer name, city or route** in the search box and press **Search**. **More filters** adds status, dates and balance. Click a column heading to sort; click again to reverse. The grey note above the list tells you when it is filtered; the **x** button clears it.

## Adding a job

**All Jobs -> New job.** Required: job number (letters, numbers and `- _ / .`, must be unique), customer first and last name, from, to, broker and the **pickup date**. The **1st available date** (the first day the customer can accept delivery) is optional: leave it empty when it is not known yet and the job shows **TBA**. A TBA job is never Ready for Delivery: once picked up it waits in Jobs in Storage, before pickup it stays in Future Jobs. Optional: the **customer's phone number** (on a phone it becomes a tap-to-call link), a **second phone number** and the **customer email** (both shown on Job Details and the printed order slip, searchable, and in the full export / import as Second Phone and Customer Email), job location, CF (cubic feet), notes, and, if you may see money, balance and storage fee.

**Storage fee is automatic:** A-CF × rate (default 0.6, so A-CF 1000 → 600.00) for each month, starting when a job has waited more than 30 days since its **pickup date** (days 31-60 = 1 month, 61-90 = 2 months, and so on; a part month counts as a full month). You never type it; a manager can type an *override* if a job needs a different amount. It **stops at delivery**: a delivered job keeps the fee it had on its delivery date (it only changes if someone edits that job's CF, dates or override, or reopens it). The Job Details page explains how the fee was worked out.

Amounts are plain numbers: `1200` or `1200.50`. No `$`, no commas, at most two decimals.

The job appears in **Ready for Delivery** or **More Than 30 Days** automatically.

## Moving a job along

Open the job. The buttons at the top show what you can do next:

1. **Move to Stage** (booked -> stage): **one click** on the job's row in any list or on its page. When your administrator has listed carriers in Settings, a small window asks for the **carrier** (choose from the list, required) and the **driver's name** (required since v1.70.0) and phone (optional; choose a known driver and the phone fills in). A job in Stage or In Transit always keeps a carrier and a driver: they can be changed on Edit but not emptied. The loaded date is **not** saved yet.
2. **Move to In Transit** (stage -> in transit): **one click**. The carrier and driver are kept and today's date is saved as the **Loaded date**. (A booked job can also go straight to In Transit from its page.)
3. **Mark as Delivered** (in transit -> delivered): **one click**, on the In Transit list or on the job's page. Today's date is saved as the **Delivery date**.
4. **Back to Booked** (from Stage, clears the carrier), **Put on hold** or **Cancel job**: a short reason is required for hold and cancel. **Resume** brings an on-hold job back to Booked.
5. Managers and administrators can **Reopen** delivered or cancelled jobs.

If a click happened late, an administrator or anyone who may edit can correct the dates under **Edit**. Under **Edit**, a job that is staged or in transit also has its **Carrier** box (carrier from the list, driver name and phone).

Everything you do is written into the job's **history** (who, when, any note). If someone else changed the job a moment ago, you will be told and nothing is overwritten.

## Editing and deleting

**Edit** on the job page. If you leave a form with unsaved changes the browser asks you to confirm. **Delete** moves a job to the **Trash** (managers and administrators): it disappears from the lists but can be restored from **Deleted Jobs** in the sidebar (also **All Jobs -> Trash**): press **Restore** and the job comes back with all its data and the same Job #.

## Importing a list (managers and administrators)

1. **Import Jobs**, download the **CSV template** (or use your own sheet: the column names are matched loosely).
2. Upload the file. Read the **preview**: how many rows are ready, and which have problems and why.
3. Press **Import**. Problem rows are skipped; download the problem report, fix those rows and upload them again.

## Exporting

On any list press **Export -> CSV** or **Excel**. You get exactly the jobs matching your current search and filters. Open CSV in Excel normally; accents display correctly.

## Foreman trips (managers)

**Foremen** lists the people who pick jobs up; **Trips -> New trip** records one trip: trip number, foreman, when it began and ended, who collected, and a row for every job picked up. Type the job number and the customer and "from" are filled in for you. Each row of a trip is an **entry**: the job number, the **date**, the **activity** (Pickup / Delivery / Other), **From** and **To**, **BH collected** and **Foreman collected** (amounts), the expenses with **Gallon** right after Diesel (fuel, up to 3 decimals such as 62.347; not part of Total expenses), and Zelle. (The old BH and Foreman columns are no longer typed since v1.56.0; a row that already had them keeps them and shows them small as "old BH" / "old Foreman".) The same job can have several entries (for example Pickup on one day and Delivery the next); there is no limit, and if two entries look exactly alike you get a note after saving so you can check it was not a slip. Fill in the expense amounts (Diesel, Hotels, Helper, Misc, Commission, Extra) exactly as they are; the trip page adds up each column and shows **Total expenses**. Spare rows may stay empty. **To delete one entry** (a mistake) without deleting the trip, open the trip's **Edit**, tick **Remove** at the start of that row and press **Save changes**; the other entries stay. Search finds a trip by number, foreman, collected by, job number or customer. If you may not see expenses, those columns are simply not there. **Trips -> By foreman** adds the expenses up per foreman for a period, and **Export CSV** (on the trip list and on the report) downloads exactly what you are looking at for Excel. **You can create a trip before any job exists** (number, foreman, dates), then choose it when you create a job, or type a job number in the **Add job** box on the trip page. **A Job # belongs to one job only:** New Job refuses a number that already exists (even in another letter case, or in the Trash). For another day of the same job, add an **entry** on its trip, which never creates a job, has its own expenses, and counts in the trip's total. **Total to BH counts once per job on a trip** (since v1.72.0): when the same job has entries on several days, its Total to BH is counted on its first day only; the later days show "counted on" that date instead of an amount, and the trip total and the CSV export follow the same rule. Another trip with the same job counts it on that trip. **Every job has a Foreman and a Trip** (choose them on Add/Edit Job, or put the job on a trip from the Trips pages): the trip brings its foreman, and the job appears on the trip. A job's own page lists its trips and has **Add to a trip** and **New trip with this job** buttons; the dashboard has a small trips card. **To take a job off a trip** (not the whole trip, and the job stays on the board), use **Remove** on its entry on the trip page, or **Remove from trip** in the job page's Foreman trips box; **Move to trip / foreman** there moves all its entries, with their expenses, to another trip. A trip with jobs on it cannot be deleted; an empty one can. Deleting a trip never deletes its jobs; a foreman who left is deactivated, not deleted.

## Storage Job ID label

On a job's page click **Print Storage Label**. A new tab opens a full-page sheet with the company logo (from Settings), **Storage Job ID**, and, in large type and in this order, Job Number, Customer Name, Moving To, Pick Up Date, Delivery Date, Sticker Color (color – range), Lot Number and Pads; the print window opens by itself. Choose your paper size (Letter, Legal or A4) and scale **Default**; the label fills that paper, with any spare space at the top. Before delivery the Delivery Date shows the 1st available date (marked so); if that is TBA the line is left blank to write on. An empty line is left blank to write on.

**Print Slip** (next to it) prints the **Moving Order Slip** for the moving team on one page (Letter, Legal or A4): the call-24-hours reminder, status, job no., customer, pickup, from and to, CF, delivery company (carrier, or foreman before one is chosen), lot / color / range, pads, notes, driver lines and, for people who may see money, the total, the payments (deposit + paid + paid at delivery), any discount and the balance; they always add up to the job's balance.

## Pickup details and the calendar

A job has a **Pickup time** (any text, such as 08-10AM), **Reference** (any text, up to 100 characters; it replaced Miles in v1.69.0) and four ticks: **Confirmed**, **E-Signed**, **Job Docs**, **Bill of Lading**. **Future Jobs** are booked jobs with a pickup date today or later (a job picked up today stays here until tomorrow). The **Calendar** shows **every job** on its pickup day, past and future, month by month, with its status; cancelled jobs are faded and crossed out, deleted jobs are not shown. A trip entry with the activity Pickup on another day shows as a dashed "2nd pickup".

## Carrier Statement (managers and administrators)

**Carrier Statement** works out, from the jobs, what a carrier, a driver or a company is owed or owes. Choose a **Carrier**, a **Driver** and/or a **Company** (a company is the job's Broker); leave the dates empty to include every job in Stage, In Transit and Delivered.

- Each job has its own **Carrier rate (per CF)**, typed on the job under Edit -> Cargo & money.
- **CF Pay = Carrier rate x A-CF** (the actual cubic feet). A job with no rate or no A-CF shows a dash, a yellow notice says so, and the result says "(not final)".
- **Total Due = Bal. Due total - CF Pay total - Labor - Pads + Paid / adjustment.** Labor, Pads and Paid / adjustment are optional boxes; a minus sign is allowed (money already paid is typed as a minus).
- Under the total it says who owes whom: **"Carrier owes company"** when Total Due is positive, **"Company owes carrier"** when it is negative.
- **Print** (or Save as PDF) gives a clean page with your company header, Remarks and Signature. **Download CSV** gives the same rows.

Nothing is saved by looking at a statement. To keep it, press **Save as an invoice**.

## Invoices (managers and administrators)

**Saving a carrier invoice fills in its jobs** (since v1.74.0): a job on the invoice that has no Carrier or no Driver yet gets the invoice's Carrier and Driver (and the driver's phone), so **Move to Stage / In Transit** opens with them filled in. A carrier, driver or phone already on a job is never changed. If you correct the invoice's Carrier or Driver later (a typo), the jobs it filled in follow the correction. **The invoice can come first** (since v1.84.0): if a job number on a carrier invoice is not a job yet, the job gets the invoice's Carrier, Driver and phone as soon as it is added, imported or renamed to that number.

**The list:** each row has **View**, **PDF** (choose "Save as PDF" in the print window) and **Edit** (the lines). Filter by Company, Driver, Customer, Phone, status and dates; **Show totals** lists the totals of what you see.

**Carriers page:** the carrier companies with their phone, address, US DOT and MC (menu Carriers, for managers and administrators). **Carrier, driver and customer:** in the Carrier box pick a carrier or type a new one; it is saved for next time. A driver you type is saved (with the phone) in Drivers. The customer's first name is a plain box: type it (v1.46.0).

**Rate on an invoice line:** up to 4 decimals (3.125 is fine). The job's own Carrier rate has 2.

**Customer payments on a job (v1.62.0):** on the job page, the **Payments** box records each payment the customer makes (amount, date, note). It is added to **Paid** and the **Balance due** goes down; **Remove** takes one back. Once a job has payments, Paid on the job form is locked (it is their total). The **Broker** is required when a job is added or edited.

**Typing an invoice:** open **Invoice / Carrier** and press **New invoice**, or press **New invoice** in the Invoices box of a job page (that job is then on the first line, with its carrier and driver). To put the job on an invoice you already have, choose it under **Or add it to an existing invoice** on the job page (open, not paid invoices of the job's carrier) and press **Add to invoice**: the invoice opens with the job as a new line; type its CF and press **Save changes**. The **carrier and the driver are required**. Type the **Job #** of each line: the company, customer, phone, from, to, Bal. Due and Rate are filled from the job; **type the CF yourself** (it is never copied from the job). A Bal. Due left empty or at 0.00 is filled from the job when you save. CF x Rate is the fee. Add Labor, Pads and Paid yourself if needed (they start empty and are never copied from trips or jobs), and save. **Edit lines** on an invoice changes its lines and amounts later; the number and the paid status stay. A voided invoice cannot be changed.

- **A job can be on only one invoice** (of any kind) that is not voided. Saving an invoice with a job that is already on another one is refused and names that invoice: remove the job from it, or void it, first. A job that has a carrier can be billed **only to its own carrier**, and while it is on an invoice its carrier cannot be changed (void the invoice first).
- **Bal. Due follows the job:** on an open invoice (not paid, not voided) a line linked to a job takes the job's Balance due whenever the job is saved or imported, and the invoice total is worked out again. Paid and voided invoices never change.
- **Balance due = Total to BH - Paid - Discount - Paid at delivery** (Paid at delivery comes off since v1.49.0).
- **Payments (partial or full):** on an invoice, the **Payments** box shows the Total due, Paid so far and the Balance. Type the amount (a part of the balance is fine), the date and an optional note (check #, Zelle, cash) and press **Record payment**. The invoice shows **Part paid** with what is left; when the balance reaches 0 it is marked **Paid** on the date of that payment. **Remove** takes a payment back (the invoice opens again if something is owed). A payment cannot be more than the balance or dated in the future. The printed invoice shows Payments received and the Balance.
- On an invoice you can change the date, the remarks and Labor, Pads and Paid / adjustment, **mark it paid** (with a date) or not paid, **print** it, or **void** it with a reason (it stays on file, its number is never used again, and its jobs can be invoiced again). A paid invoice must be marked not paid before it can be voided.
- Company invoices are no longer made from a carrier invoice (a job can be on only one invoice). Those made before v1.51.0 are listed on their carrier invoice: void the ones you do not need.
- **Invoice / Carrier** lists them (search by number, name, customer, phone or job #; filter by status, type and dates; totals are shown per kind) and exports them: **Invoices CSV**, **Lines CSV**, **Everything (ZIP)** (needs the export permission).

## Companies and Drivers (managers and administrators)

A **company** is the same as a job's **Broker**; a **driver** is the same as a job's **Driver name** (they are matched by name, letter case ignored). Keep their details here: a company's address, city, phone, DOT and MC number (printed on company statements and invoices), a driver's phone and licence number (the phone fills in when you choose the driver on a job; the licence is printed on the driver statement and invoice). Each page also lists the names that are on jobs but have no details yet, with an **Add details** button.

## Questions

| | |
|---|---|
| "I cannot see Carrier Statement or Invoices" | Your role does not include them (they show balances); ask an administrator |
| "The statement says (not final)" | A job on it has no Carrier rate or no A-CF: open the job and fill them in |
| "Save as invoice says every job is already on an invoice" | Those jobs are on an open invoice of that kind; tick the box to invoice them again, or void the other invoice |
| "I cannot see balances" | Your role does not include financial information |
| "I cannot import / delete / see Users" | Your role does not include it; ask an administrator |
| "The job is not in Ready for Delivery" | Its status must be Booked, it must be picked up, and the 1st available date must be filled in (not TBA) and within 30 days (or the day limit your administrator set) |
| "It says access denied" | Your role does not allow that page |
| "I typed 12.345 and it was refused" | Money has at most two decimals |
| "I was signed out" | 30 minutes without activity, or 8 hours since you signed in |
| "My password does not work" | After 5 tries the account locks for 15 minutes; ask an administrator to unlock or reset it |
