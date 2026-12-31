<?php

namespace App\Http\Requests\Student;

use App\Models\Student;
use Illuminate\Foundation\Http\FormRequest;

class RegisterStudentRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            // Student identity
            'first_name' => 'required|string|max:100',
            'middle_name' => 'nullable|string|max:100',
            'last_name' => 'required|string|max:100',
            'admission_no' => 'nullable|string|max:30',
            'gender' => 'required|in:male,female',
            'date_of_birth' => 'required|date|before:today',
            'birth_certificate_no' => 'nullable|string|max:50',
            'nationality' => 'nullable|string|max:50',
            'photo' => 'nullable|file|mimes:jpg,jpeg,png,webp|max:8192',
            'blood_group' => 'nullable|string|max:10',
            'allergies' => 'nullable|string|max:255',
            'medical_conditions' => 'nullable|string|max:1000',
            'address' => 'nullable|string|max:500',
            'religion' => 'nullable|string|max:50',
            'region' => 'nullable|string|max:100',
            'district' => 'nullable|string|max:100',
            'ward' => 'nullable|string|max:100',
            'street' => 'nullable|string|max:100',
            'status' => 'required|in:active,transferred,graduated,dropped,sponsored,orphaned,half_sponsored',
            'sponsorship_type' => 'nullable|in:none,half,full,full_paid',
            'notes' => 'nullable|string',

            // Enrollment
            // Set by the UI when the user confirms a flagged duplicate is a
            // genuinely different child who shares a name and birth date.
            'confirm_duplicate' => 'sometimes|boolean',
            'school_id' => 'required|exists:schools,id',
            'school_class_id' => 'required|exists:school_classes,id',
            'academic_year_id' => 'required|exists:academic_years,id',
            'term_id' => 'required|exists:terms,id',
            'enrollment_date' => 'required|date',
            'previous_school' => 'nullable|string|max:200',

            // Identifications
            'identifications' => 'nullable|array',
            'identifications.*.type' => 'required_with:identifications|string|in:nida,driving_license,voter_id,passport,birth_certificate,student_id,other',
            'identifications.*.number' => 'required_with:identifications|string|max:100',
            'identifications.*.expires_at' => 'nullable|date|after:today',
            'identifications.*.is_primary' => 'nullable|boolean',

            // Guardians
            'guardians' => 'required|array|min:1',
            'guardians.*.full_name' => 'required|string|max:200',
            'guardians.*.relationship' => 'required|in:father,mother,guardian',
            'guardians.*.phone' => 'nullable|string|max:20',
            'guardians.*.alt_phone' => 'nullable|string|max:20',
            'guardians.*.email' => 'nullable|email|max:200',
            'guardians.*.national_id' => 'nullable|string|max:50',
            'guardians.*.address' => 'nullable|string',
            'guardians.*.is_primary_contact' => 'nullable|in:true,false,1,0,yes,no',

            // Financial
            'total_tuition_fee_cents' => 'nullable|integer|min:0',
            // 'full_paid' sponsorship only: amount the sponsor covers, separate from
            // the fee itself — recorded as a payment against the invoice.
            'sponsored_amount_cents' => 'nullable|integer|min:0',
            'discount_type' => 'nullable|in:sibling,staff,sponsor,other',
            'discount_amount_cents' => 'nullable|integer|min:0',
            'opening_balance_cents' => 'nullable|integer|min:0',
            'generate_first_invoice' => 'nullable|boolean',

            // Migration: existing student payment history
            'is_existing_student' => 'nullable|boolean',
            'migration_mode' => 'nullable|in:detailed,lumpsum',
            // Payment history — lenient validation, detailed mode only enforced in controller.
            // An academic year has at most four terms, so more than four entries is
            // always a mistake (or a tampered request) regardless of student type.
            'payment_history' => 'nullable|array|max:4',
            'payment_history.*.term_id' => 'nullable|exists:terms,id',
            'payment_history.*.academic_year_id' => 'nullable|exists:academic_years,id',
            'payment_history.*.fee_amount_cents' => 'nullable|integer|min:1',
            'payment_history.*.payments' => 'nullable|array',
            // min:0, not min:1 — a payment row with amount 0 means "nothing paid yet
            // for this term" and is a valid state; the import service already skips
            // creating a Payment record for it (StudentRegistrationService::importPaymentHistory).
            'payment_history.*.payments.*.amount_cents' => 'nullable|integer|min:0',
            'payment_history.*.payments.*.paid_at' => 'nullable|date|before_or_equal:today',
            'payment_history.*.payments.*.method' => 'nullable|in:cash,mpesa,bank,cheque',
            'payment_history.*.payments.*.notes' => 'nullable|string|max:300',
            // Lump sum mode: annual summary
            'lumpsum_total_charged_cents' => 'nullable|integer|min:0',
            'lumpsum_total_paid_cents' => 'nullable|integer|min:0',
            'lumpsum_payment_date' => 'nullable|date|before_or_equal:today',
        ];
    }

    public function messages(): array
    {
        return [
            // Student identity
            'first_name.required' => __('First name is required.'),
            'first_name.max' => __('First name must not exceed 100 characters.'),
            'last_name.required' => __('Last name is required.'),
            'last_name.max' => __('Last name must not exceed 100 characters.'),
            'gender.required' => __('Please select a gender.'),
            'gender.in' => __('Gender must be "male" or "female".'),
            'date_of_birth.required' => __('Date of birth is required.'),
            'date_of_birth.date' => __('Date of birth is not a valid date.'),
            'date_of_birth.before' => __('Date of birth must be before today.'),
            'status.required' => __('Student status is required.'),
            'status.in' => __('Invalid student status.'),
            'photo.image' => __('Photo must be an image file (JPG, PNG, etc.).'),
            'photo.max' => __('Photo must not exceed 8 MB.'),
            // Identifications
            'identifications.*.type.required_with' => __('Identification type is required.'),
            'identifications.*.type.in' => __('Invalid identification type.'),
            'identifications.*.number.required_with' => __('Identification number is required.'),
            'identifications.*.expires_at.date' => __('Expiry date is not a valid date.'),
            'identifications.*.expires_at.after' => __('Expiry date must be in the future.'),
            // Enrollment
            'school_id.required' => __('Please select a school.'),
            'school_id.exists' => __('The selected school does not exist.'),
            'school_class_id.required' => __('Please select a class.'),
            'school_class_id.exists' => __('The selected class does not exist.'),
            'academic_year_id.required' => __('Please select an academic year.'),
            'academic_year_id.exists' => __('The selected academic year does not exist.'),
            'term_id.required' => __('Please select a term.'),
            'term_id.exists' => __('The selected term does not exist.'),
            'enrollment_date.required' => __('Enrollment date is required.'),
            'enrollment_date.date' => __('Enrollment date is not a valid date.'),
            // Guardians
            'guardians.required' => __('At least one guardian is required.'),
            'guardians.array' => __('Guardian data is invalid.'),
            'guardians.min' => __('At least one guardian is required.'),
            'guardians.*.full_name.required' => __('Guardian full name is required.'),
            'guardians.*.relationship.required' => __('Guardian relationship is required.'),
            'guardians.*.relationship.in' => __('Relationship must be: father, mother, or guardian.'),

            'guardians.*.email.email' => __('Guardian email address is invalid.'),
            // Financial
            'discount_amount_cents.integer' => __('Discount amount must be a number.'),
            'discount_amount_cents.min' => __('Discount amount cannot be negative.'),
            'opening_balance_cents.integer' => __('Opening balance must be a number.'),
            'opening_balance_cents.min' => __('Opening balance cannot be negative.'),
            'payment_history.max' => __('An academic year has at most 4 terms.'),
        ];
    }

    /**
     * Cross-field billing rules. These live here rather than only in the UI so a
     * stale page or a tampered request cannot create a student whose discount
     * exceeds the fee, or who is billed while fully sponsored.
     */
    public function withValidator($validator): void
    {
        $validator->after(function ($validator) {
            $this->rejectLikelyDuplicate($validator);

            $sponsorship = $this->input('sponsorship_type', 'none');
            $fee = (int) $this->input('total_tuition_fee_cents', 0);
            $discountType = $this->input('discount_type');
            $discount = (int) $this->input('discount_amount_cents', 0);

            // 'full' means fully sponsored with no payments at all — it must carry
            // no fee, no discount and no payment history. 'full_paid' is the
            // variant that does still bill, so it is excluded here.
            if ($sponsorship === 'full') {
                if ($fee > 0) {
                    $validator->errors()->add(
                        'total_tuition_fee_cents',
                        __('A fully sponsored student with no payments cannot have a tuition fee.')
                    );
                }
                if (! empty($this->input('payment_history'))) {
                    $validator->errors()->add(
                        'payment_history',
                        __('A fully sponsored student with no payments cannot have payment history.')
                    );
                }

                return;
            }

            // Every other type must carry a positive fee.
            if ($fee <= 0) {
                $validator->errors()->add(
                    'total_tuition_fee_cents',
                    __('Total tuition fee is required.')
                );
            }

            // 'full_paid': the sponsor's covered amount is separate from the fee —
            // it must be entered, and it can never exceed the fee it applies to.
            if ($sponsorship === 'full_paid') {
                $sponsored = (int) $this->input('sponsored_amount_cents', 0);
                if ($sponsored <= 0) {
                    $validator->errors()->add(
                        'sponsored_amount_cents',
                        __('Enter the amount the sponsor is covering.')
                    );
                } elseif ($fee > 0 && $sponsored > $fee) {
                    $validator->errors()->add(
                        'sponsored_amount_cents',
                        __('Sponsored amount cannot be greater than the total tuition fee.')
                    );
                }
            }

            // A discount type without an amount is meaningless, and a discount can
            // never exceed the fee it is applied to.
            if ($discountType) {
                if ($discount <= 0) {
                    $validator->errors()->add(
                        'discount_amount_cents',
                        __('Enter the discount amount for the selected discount type.')
                    );
                } elseif ($fee > 0 && $discount > $fee) {
                    $validator->errors()->add(
                        'discount_amount_cents',
                        __('Discount cannot be greater than the total tuition fee.')
                    );
                }
            } elseif ($discount > 0) {
                $validator->errors()->add(
                    'discount_type',
                    __('Select a discount type for the amount entered.')
                );
            }

            // Term fees for the year cannot exceed the annual tuition fee, and
            // — independent of that annual relationship — a term's recorded
            // payments can never exceed that term's own fee: paying more than
            // what was billed for one specific term is never legitimate, no
            // matter how the fee relates to the annual total.
            $history = $this->input('payment_history', []);
            if (is_array($history) && $history) {
                $sumOfFees = 0;
                $totalPaid = 0;

                foreach ($history as $i => $entry) {
                    $entryFee = (int) ($entry['fee_amount_cents'] ?? 0);
                    $sumOfFees += $entryFee;

                    $entryPaid = array_sum(array_map(
                        fn ($p) => (int) ($p['amount_cents'] ?? 0),
                        $entry['payments'] ?? []
                    ));
                    $totalPaid += $entryPaid;

                    if ($entryFee > 0 && $entryPaid > $entryFee) {
                        $validator->errors()->add(
                            "payment_history.{$i}.payments",
                            'Payments recorded for this term exceed its fee amount.'
                        );
                    }
                }

                if ($fee > 0 && $sumOfFees > $fee) {
                    $validator->errors()->add(
                        'payment_history',
                        __('The terms total more than the annual tuition fee.')
                    );
                }

                $chargedCap = $fee > 0 ? $fee : $sumOfFees;
                if ($chargedCap > 0 && $totalPaid > $chargedCap) {
                    $validator->errors()->add(
                        'payment_history_paid_total',
                        __('Total paid across all terms exceeds the Total Charged amount.')
                    );
                }
            }
        });
    }

    /**
     * Block a second registration of the same child.
     *
     * There was no duplicate check at all, so a double-submitted form — or a
     * second attempt after an uncertain first one — silently created a whole
     * second student, with their own admission number, their own invoices and
     * their own payment records. Four such pairs reached production, three of
     * them carrying identical payment totals, which overstates collections.
     *
     * Name alone is not enough to refuse on: namesakes are common. Matching on
     * name AND date of birth is specific enough that a hit is nearly always the
     * same child, and the caller can still override with confirm_duplicate for
     * the genuine case of two children who share both.
     */
    private function rejectLikelyDuplicate($validator): void
    {
        if ($this->boolean('confirm_duplicate')) {
            return;
        }

        $dob = $this->input('date_of_birth');
        if (! $dob) {
            return;
        }

        $existing = Student::withoutGlobalScopes()
            ->whereRaw('LOWER(TRIM(first_name)) = ?', [mb_strtolower(trim((string) $this->input('first_name')))])
            ->whereRaw('LOWER(TRIM(last_name)) = ?', [mb_strtolower(trim((string) $this->input('last_name')))])
            ->whereDate('date_of_birth', $dob)
            ->with('currentEnrollment')
            ->first();

        if (! $existing) {
            return;
        }

        $admission = $existing->currentEnrollment?->admission_number;

        $validator->errors()->add(
            'duplicate_student',
            trim(sprintf(
                '%s (born %s) is already registered%s. Confirm to register anyway if this is a different child.',
                $existing->fullName(),
                $dob,
                $admission ? ' as '.$admission : ''
            ))
        );
    }
}
