<?php

namespace App\Support;

use Illuminate\Http\Request;

/**
 * The optional details printed on business documents (order numbers, vehicle, terms, e-invoice, e-way bill…).
 * They are kept together as JSON on the record; each kind of document asks only for those it prints.
 */
class PrintFields
{
    /** key => [label, type, max] */
    protected const FIELDS = [
        'original_invoice' => ['Original invoice no. & date', 'text', 60],
        'reference' => ['Reference no. & date', 'text', 60],
        'buyer_ref' => ["Buyer's ref. / order no.", 'text', 60],
        'payment_terms' => ['Mode / terms of payment', 'text', 60],
        'other_references' => ['Other references', 'text', 60],
        'buyer_order_no' => ["Buyer's order no.", 'text', 60],
        'buyer_order_date' => ["Buyer's order date", 'date', null],
        'delivery_note' => ['Delivery note', 'text', 60],
        'delivery_note_date' => ['Delivery note date', 'date', null],
        'dispatch_doc_no' => ['Dispatch doc no.', 'text', 60],
        'dispatched_through' => ['Dispatched through', 'text', 60],
        'destination' => ['Destination', 'text', 60],
        'lr_number' => ['Bill of lading / LR-RR no.', 'text', 60],
        'vehicle_number' => ['Motor vehicle no.', 'text', 20],
        'terms_of_delivery' => ['Terms of delivery', 'textarea', 500],
        'irn' => ['IRN', 'text', 64],
        'ack_no' => ['Ack no.', 'text', 30],
        'ack_date' => ['Ack date', 'date', null],
        'einvoice_qr' => ['e-Invoice QR text (signed QR code from the e-invoice portal)', 'textarea', 4000],
        'eway_bill_no' => ['e-Way bill no.', 'text', 20],
        'eway_generated_at' => ['e-Way bill generated on', 'datetime-local', null],
        'eway_valid_upto' => ['e-Way bill valid up to', 'datetime-local', null],
        'eway_distance' => ['Approx. distance (km)', 'number', 5],
        'transporter_id' => ['Transporter ID', 'text', 20],
        'transporter_name' => ['Transporter name', 'text', 100],
        'eway_qr' => ['e-Way bill QR text', 'textarea', 1000],
        'consignee_name' => ['Ship to: name', 'text', 150],
        'consignee_gstin' => ['Ship to: GSTIN', 'text', 15],
        'consignee_state' => ['Ship to: state', 'text', 100],
        'consignee_address' => ['Ship to: address', 'textarea', 500],
    ];

    protected const CONSIGNEE = ['consignee_name', 'consignee_gstin', 'consignee_state', 'consignee_address'];

    protected const EINVOICE = ['irn', 'ack_no', 'ack_date', 'einvoice_qr'];

    /** Section heading => field keys, per kind of document. */
    public static function sections(string $kind): array
    {
        $details = match ($kind) {
            'invoice' => ['delivery_note', 'delivery_note_date', 'payment_terms', 'reference', 'other_references', 'buyer_order_no', 'buyer_order_date', 'dispatch_doc_no', 'dispatched_through', 'destination', 'lr_number', 'vehicle_number', 'terms_of_delivery'],
            'sales_order' => ['buyer_ref', 'payment_terms', 'other_references', 'dispatched_through', 'destination', 'terms_of_delivery'],
            'credit_note' => ['original_invoice', 'payment_terms', 'other_references', 'buyer_order_no', 'buyer_order_date', 'dispatch_doc_no', 'dispatched_through', 'destination', 'terms_of_delivery'],
            'debit_note' => ['original_invoice', 'other_references', 'lr_number', 'vehicle_number'],
            'purchase_order' => ['reference', 'payment_terms', 'other_references', 'dispatched_through', 'destination', 'terms_of_delivery'],
            'delivery_note' => ['reference', 'payment_terms', 'other_references', 'buyer_order_no', 'buyer_order_date', 'dispatch_doc_no', 'dispatched_through', 'destination', 'terms_of_delivery'],
        };
        $sections = ['Printed details' => $details];

        if ($kind !== 'purchase_order') {
            $sections['Ship to (only if different from bill to)'] = self::CONSIGNEE;
        }
        if (in_array($kind, ['invoice', 'credit_note', 'debit_note'], true)) {
            $sections['e-Invoice'] = self::EINVOICE;
        }
        if ($kind === 'invoice') {
            $sections['e-Way bill'] = ['eway_bill_no', 'eway_generated_at', 'eway_valid_upto', 'eway_distance', 'transporter_id', 'transporter_name', 'eway_qr'];
        }

        return array_map(fn ($keys) => array_map(
            fn ($key) => ['key' => $key, 'label' => self::FIELDS[$key][0], 'type' => self::FIELDS[$key][1], 'max' => self::FIELDS[$key][2]],
            $keys,
        ), $sections);
    }

    /** Validates the "details" inputs of a kind of document and returns the filled ones. */
    public static function validated(Request $request, string $kind): array
    {
        $rules = $names = [];
        foreach (collect(self::sections($kind))->flatten(1) as $field) {
            $rules['details.'.$field['key']] = match ($field['type']) {
                'date', 'datetime-local' => ['nullable', 'date'],
                'number' => ['nullable', 'integer', 'min:0', 'max:99999'],
                default => ['nullable', 'string', 'max:'.$field['max']],
            };
            $names['details.'.$field['key']] = $field['label'];
        }
        $rules['details.irn'][] = 'regex:/^[a-fA-F0-9]{64}$/';
        if (! isset($names['details.irn'])) {
            unset($rules['details.irn']);
        }

        $data = $request->validate($rules, ['details.irn.regex' => 'An IRN has exactly 64 letters and digits.'], $names);

        return collect($data['details'] ?? [])->filter(fn ($v) => $v !== null && $v !== '')->all();
    }
}
