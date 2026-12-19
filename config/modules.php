<?php

/*
|--------------------------------------------------------------------------
| ERP Modules
|--------------------------------------------------------------------------
|
| Every module listed here shows up in the sub-admin permission matrix and
| the sidebar. Add a new module by adding a key here; access is then
| controlled per user with the "module:<key>,<action>" route middleware
| or the @module('<key>', '<action>') Blade directive.
|
| Actions: show, view, create, edit, delete
|
| Optional keys:
|   group — modules sharing a group are shown together under an expandable
|           sidebar heading (group labels live in App\Support\Modules).
|   route — named route the module opens; defaults to the placeholder page.
|
*/

return [
    'neck_master' => ['label' => 'Neck Master', 'icon' => 'tag', 'group' => 'masters', 'route' => 'masters.necks.index', 'description' => 'Neck finishes with size, type, height and diameters, each with its own serial number.'],
    'mould_master' => ['label' => 'Mould Master', 'icon' => 'cube', 'group' => 'masters', 'route' => 'masters.moulds.index', 'description' => 'Preform and blow moulds with capacity, neck size and compatible machines.'],
    'machine_master' => ['label' => 'Machine Master', 'icon' => 'cog', 'group' => 'masters', 'route' => 'masters.machines.index', 'description' => 'Preform and blow moulding machines with tonnage, size range and moulds.'],
    'product_master' => ['label' => 'Product Master', 'icon' => 'box', 'group' => 'masters', 'route' => 'masters.products.index', 'description' => 'Bottles, jars and preforms — manufactured or traded — each with its mould.'],

    // Sales & CRM — every screen is about the product a buyer wants, from enquiry to repeat order.
    'lead_finder' => ['label' => 'Lead Finder', 'icon' => 'search', 'group' => 'sales', 'route' => 'sales.lead-finder.index', 'description' => 'Find businesses on Google Maps by type, keyword, state and city (up to 200 a day) and add them to Leads.'],
    'sales_leads' => ['label' => 'Leads', 'icon' => 'user-plus', 'group' => 'sales', 'route' => 'sales.leads.index', 'description' => 'Product enquiries with their source, specs, quantity and target price.'],
    'sales_qualification' => ['label' => 'Buyer Qualification', 'icon' => 'shield', 'group' => 'sales', 'route' => 'sales.qualification.index', 'description' => 'Score buyers on volume, price, mould fit, timeline and payment.'],
    'sales_quotations' => ['label' => 'Quotations', 'icon' => 'document', 'group' => 'sales', 'route' => 'sales.quotations.index', 'description' => 'Product quotations with revisions, samples, validity and win / loss tracking.'],
    'sales_followups' => ['label' => 'Follow-ups', 'icon' => 'clock', 'group' => 'sales', 'route' => 'sales.followups.index', 'description' => 'Scheduled calls, visits and reminders, with overdue tracking.'],
    'sales_retention' => ['label' => 'Customer Retention', 'icon' => 'refresh', 'group' => 'sales', 'route' => 'sales.retention.index', 'description' => 'Customers, repeat orders by product and reorder reminders.'],

    // Order Management — customer master, then sales orders, then their approval.
    'orders_customers' => ['label' => 'Customer Master', 'icon' => 'users', 'group' => 'orders', 'route' => 'orders.customers.index', 'description' => 'Customer details, addresses, GST, credit limit and payment terms.'],
    'orders_sales' => ['label' => 'Sales Orders', 'icon' => 'document', 'group' => 'orders', 'route' => 'orders.sales.index', 'description' => "Customers' orders for Product Master products, from entry to submission."],
    'orders_approval' => ['label' => 'Order Approval', 'icon' => 'shield', 'group' => 'orders', 'route' => 'orders.approval.index', 'description' => 'Review submitted orders with credit and product checks; approve or reject.'],

    // Accounts — double-entry books: every type of ledger, vouchers and the trial balance.
    'accounts_ledgers' => ['label' => 'All Accounts', 'icon' => 'document', 'group' => 'accounts', 'route' => 'accounts.ledgers.index', 'description' => 'Customers, suppliers, cash, bank and expense accounts — who owes what, and a statement for each.'],
    'accounts_vouchers' => ['label' => 'Money Entries', 'icon' => 'banknotes', 'group' => 'accounts', 'route' => 'accounts.vouchers.index', 'description' => 'Money received, money paid, sale and purchase bills, and cash ↔ bank transfers.'],
    'accounts_trial_balance' => ['label' => 'Balance Summary', 'icon' => 'chart', 'group' => 'accounts', 'route' => 'accounts.trial-balance.index', 'description' => 'What you have, what customers owe you and what you owe — on any date.'],

    // Documents in the company's printed format. Tax invoices and sales orders are printed from their own pages.
    'credit_notes' => ['label' => 'Credit Notes', 'icon' => 'document', 'group' => 'documents', 'route' => 'documents.credit-notes.index', 'description' => 'Credit notes to customers for returns and rate differences; posted to Accounts.'],
    'debit_notes' => ['label' => 'Debit Notes', 'icon' => 'document', 'group' => 'documents', 'route' => 'documents.debit-notes.index', 'description' => 'Debit notes to customers or suppliers; posted to Accounts.'],
    'purchase_orders' => ['label' => 'Purchase Orders', 'icon' => 'truck', 'group' => 'documents', 'route' => 'documents.purchase-orders.index', 'description' => 'Printed purchase orders to suppliers for material, moulds and machinery.'],
    'delivery_challans' => ['label' => 'Delivery Challans', 'icon' => 'truck', 'group' => 'documents', 'route' => 'documents.delivery-challans.index', 'description' => 'Delivery notes for goods sent out for repair, job work or delivery.'],

    // Gate: give a gateman only this right ("Show" + "Create") and all they can do is upload bill photos.
    // Gate: check goods going out against their gate pass (made with the POS bill) and record the exit. Give a gateman "Show" + "Edit".
    'gate_pass' => ['label' => 'Gate Pass', 'icon' => 'truck', 'route' => 'gate-pass.index', 'description' => 'Scan or enter a gate pass, check the vehicle and goods, and let them out; each pass works once.'],
    'bill_upload' => ['label' => 'Upload Bill', 'icon' => 'download', 'route' => 'bill-upload.create', 'description' => 'Take a photo of a bill at the gate and send it to accounts.'],

    // HR & Payroll — employees are records only; they never get a login.
    'hr_employees' => ['label' => 'Employees', 'icon' => 'users', 'group' => 'hr', 'route' => 'hr.employees.index', 'description' => 'Employee records, salary structure, statutory and bank details.'],
    'hr_shifts' => ['label' => 'Shifts & Rotation', 'icon' => 'clock', 'group' => 'hr', 'route' => 'hr.shifts.index', 'description' => 'Shift timings, weekly roster, shift assignment and rotation.'],
    'hr_attendance' => ['label' => 'Attendance', 'icon' => 'calendar', 'group' => 'hr', 'route' => 'hr.attendance.index', 'description' => 'Daily attendance marking and the monthly muster roll.'],
    'hr_payroll' => ['label' => 'Payroll & Salary Slips', 'icon' => 'banknotes', 'group' => 'hr', 'route' => 'hr.payroll.index', 'description' => 'Monthly payroll from attendance, PF / ESI / PT deductions and salary slips.'],

    'whatsapp_chat' => ['label' => 'WhatsApp Chat', 'icon' => 'chat', 'route' => 'whatsapp.index', 'description' => 'Read and reply to WhatsApp messages from customers in the panel, through the WhatsApp Business API.'],

    'pos' => ['label' => 'POS Billing', 'icon' => 'calculator', 'route' => 'pos.index', 'description' => 'Direct bills at the counter to new or existing customers, or for orders whose production is complete; posted to Accounts as paid or payment pending.'],

    // Factory — in the order work flows: make, check, pack, stock, buy.
    'production' => ['label' => 'Production', 'icon' => 'cog', 'route' => 'production.index', 'description' => 'Approved orders to make, shift / date-wise production by machine, raw material and electricity used.'],
    'quality' => ['label' => 'Quality Check', 'icon' => 'check', 'route' => 'quality.index', 'description' => 'Approve, semi-reject (reusable) or reject produced pieces, by type of product; approved pieces go on to packaging.'],
    'packaging' => ['label' => 'Packaging', 'icon' => 'cube', 'route' => 'packaging.index', 'description' => 'Pack QC-approved pieces using packing material from Inventory, note where they are stored; packed goods go into finished stock.'],
    'inventory' => ['label' => 'Inventory', 'icon' => 'box', 'route' => 'inventory.items.index', 'description' => 'Raw material, finished goods and packing stock, stock in / out, bulk stock count and low-stock alerts.'],
    'purchase' => ['label' => 'Purchase', 'icon' => 'truck', 'route' => 'purchase.requests.index', 'description' => 'Raw material and other items to buy — raised by low stock and sales orders — ordered and received into stock.'],

    // Not needed for now — uncomment to bring R&D back (existing rights rows are ignored while it is off).
    // 'rnd' => ['label' => 'R&D / Design', 'icon' => 'beaker', 'description' => 'Product master, mould design, BOM and prototypes.'],
    'reports' => ['label' => 'Reports', 'icon' => 'chart', 'description' => 'Business reports and analytics.'],
];
