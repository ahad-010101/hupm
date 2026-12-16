<?php

namespace App\Domain\Settings;

/**
 * What each setting is, and which values the code will actually accept.
 *
 * The `settings` table carries a key, a value, a type and a description. What
 * it cannot carry is the set of values the application recognises, because that
 * set lives in `match` statements and registries — and a list duplicated in the
 * database would drift from the one the code enforces.
 *
 * That matters more than it sounds. `AllocationOrderRegistry` throws on an
 * unrecognised key rather than falling back, deliberately: a typo must not
 * quietly change how money is applied. Which means a settings screen offering
 * free text would let somebody set `payment.allocation_order` to anything and
 * discover it at the next payment. So the screen offers a list, and the request
 * validates against the same list.
 *
 * A key not described here cannot be edited at all. Settings are a small, known
 * set; anything else arriving from a form is a bug or an attack, not a new
 * preference.
 */
class SettingsCatalogue
{
    /**
     * @return array<string, array{
     *     group: string,
     *     label: string,
     *     help: string,
     *     input: string,
     *     options?: array<string, string>,
     *     min?: int,
     *     max?: int,
     *     warning?: string,
     * }>
     */
    public function all(): array
    {
        return [
            /*
             | Company — shown to residents and on the public site.
             */
            'company.name' => [
                'group' => 'Company',
                'label' => 'Company name',
                'help' => 'Appears throughout the resident portal, on letters and on the public site.',
                'input' => 'text',
            ],
            'company.phone' => [
                'group' => 'Company',
                'label' => 'Office telephone',
                'help' => 'The number residents are given when they are asked to contact the office.',
                'input' => 'text',
            ],
            'company.emergency_phone' => [
                'group' => 'Company',
                'label' => 'Out-of-hours emergency number',
                'help' => 'Printed on the emergency maintenance page and in the repair form. '
                    .'Must be set before go-live — a blank one is a resident with a burst pipe and nobody to ring.',
                'input' => 'text',
            ],
            'company.address' => [
                'group' => 'Company',
                'label' => 'Mailing address',
                'help' => 'Used on generated documents and the public contact page.',
                'input' => 'text',
            ],
            'company.email' => [
                'group' => 'Company',
                'label' => 'Office email address',
                'help' => 'Where the public contact form delivers. While it is blank the form is '
                    .'replaced by the office telephone number rather than accepting messages nobody receives.',
                'input' => 'text',
            ],
            'company.office_hours' => [
                'group' => 'Company',
                'label' => 'Office hours',
                'help' => 'Shown on the contact page, so somebody knows whether a call will be answered now. '
                    .'Free text, e.g. "Monday to Friday, 9am to 5pm".',
                'input' => 'text',
            ],
            'company.timezone' => [
                'group' => 'Company',
                'label' => 'Business timezone',
                'help' => 'Every business date resolves here — rent due days, grace periods, '
                    .'the day an account falls into review. Storage stays UTC.',
                'input' => 'select',
                'options' => [
                    'America/New_York' => 'Eastern (America/New_York)',
                    'America/Chicago' => 'Central (America/Chicago)',
                    'America/Denver' => 'Mountain (America/Denver)',
                    'America/Los_Angeles' => 'Pacific (America/Los_Angeles)',
                ],
                'warning' => 'Changing this moves every due date and grace expiry in the system. '
                    .'It is not a display preference.',
            ],

            /*
             | How money is applied.
             */
            'payment.allocation_order' => [
                'group' => 'Money',
                'label' => 'Payment application order',
                'help' => 'Which outstanding charge a payment meets first when it does not cover everything.',
                'input' => 'select',
                'options' => [
                    'oldest_charge_first' => 'Oldest charge first',
                    'rent_before_fees' => 'Rent before fees',
                    'newest_charge_first' => 'Newest charge first',
                ],
                'warning' => 'Applies to payments recorded from now on. Payments already applied are not re-run.',
            ],
            'payments.overpayment_behaviour' => [
                'group' => 'Money',
                'label' => 'When a resident overpays',
                'help' => 'Whether the extra is held against future rent or flagged for a refund.',
                'input' => 'select',
                'options' => [
                    'credit_forward' => 'Hold it as a credit against future rent',
                    'refund' => 'Flag it for a refund — somebody has to send it back',
                ],
            ],
            'charges.proration_method' => [
                'group' => 'Money',
                'label' => 'Part-month rent',
                'help' => 'How rent is worked out when a tenancy starts or ends mid-month.',
                'input' => 'select',
                'options' => [
                    'daily' => 'By the day',
                    'none' => 'Charge the full month regardless',
                ],
            ],
            'charges.recert_max_backdate_days' => [
                'group' => 'Money',
                'label' => 'Recertification backdating limit',
                'help' => 'How many days back a Section 8 recertification may be applied. '
                    .'Zero means a manual adjustment is required instead.',
                'input' => 'number',
                'min' => 0,
                'max' => 365,
            ],
            'deposits.tracked_in_ledger' => [
                'group' => 'Money',
                'label' => 'Security deposits on the ledger',
                'help' => 'When on, creating a new lease with a security deposit adds that amount to '
                    .'the resident\'s balance, so they can pay it online alongside their first month\'s '
                    .'rent. A deposit never accrues a late fee and never puts an account into '
                    .'Management Review. Leases created while this is off are unaffected, and nothing '
                    .'is ever added retrospectively.',
                'input' => 'bool',
                'warning' => 'Turn this on only once the existing leases are loaded. It applies to '
                    .'leases created from that moment onwards — a lease entered for a tenancy whose '
                    .'deposit was paid years ago would otherwise show it as owed.',
            ],

            /*
             | Fees. The one setting with legal exposure attached.
             */
            'fees.automation_enabled' => [
                'group' => 'Late fees',
                'label' => 'Charge late fees automatically',
                'help' => 'Ships switched off. The nightly job records that it was skipped, so '
                    .'"switched off" and "the job is broken" never look the same.',
                'input' => 'bool',
                'warning' => 'Do not switch on before an attorney has reviewed the fee terms. '
                    .'A daily fee with no maximum is currently possible: six months at $5 a day is '
                    .'$900 on top of the rent, which a Georgia magistrate may not find reasonable.',
            ],
            'fees.returned_fee_automatic' => [
                'group' => 'Late fees',
                'label' => 'Post the returned-payment fee automatically',
                'help' => 'When a bank payment bounces, whether the fee posts by itself or waits for an admin.',
                'input' => 'bool',
            ],

            /*
             | Chasing late rent.
             */
            'delinquency.trigger_day' => [
                'group' => 'Late rent',
                'label' => 'Days past due before Management Review',
                'help' => 'Counted from the contractual due date, portfolio-wide. An account with a '
                    .'balance is flagged for review on this day and loses online payment.',
                'input' => 'number',
                'min' => 0,
                'max' => 28,
                'warning' => 'This clock is separate from the grace period on each lease. A lease '
                    .'granting more grace than this loses online payment while still inside its own '
                    .'grace and before any late fee. The review queue names any lease affected.',
            ],

            /*
             | Payment methods.
             */
            'payments.cards_enabled' => [
                'group' => 'Payment methods',
                'label' => 'Accept card payments',
                'help' => 'Lets residents pay by debit or credit card as well as by bank transfer. '
                    .'The card is entered on the payment provider\'s own page and never reaches this '
                    .'system, so nothing changes about what is stored here. Cards cost roughly 2.9% '
                    .'plus 30¢ against about 25¢ for a bank transfer — set a convenience fee below '
                    .'if residents should cover that.',
                'input' => 'bool',
                // [WP-48] Stated where the switch is, because it is a duty the
                // client takes on by flipping it, not a technical footnote.
                'warning' => 'A card chargeback is NOT detected automatically, and cannot be. '
                    .'Authorize.Net is the payment gateway, not the card processor — a chargeback '
                    .'is settled between the cardholder\'s bank and yours, and the gateway is never '
                    .'told. When your merchant services provider writes to you about a disputed '
                    .'payment, somebody must record it on the Payments screen; until they do, the '
                    .'resident will show as paid for money that has already been taken back. '
                    .'Bank transfers are unaffected — a returned eCheck is reported and handled '
                    .'automatically.',
            ],
            'payments.echeck_enabled' => [
                'group' => 'Payment methods',
                'label' => 'Accept bank transfers (ACH)',
                'help' => 'Lets residents and housing authorities pay from a bank account. '
                    .'Switch this OFF if eCheck.Net is not enabled on the Authorize.Net merchant '
                    .'account: the gateway silently ignores the request for bank fields and shows '
                    .'a card form instead, so a resident who chose a bank transfer is quoted the '
                    .'bank fee and then handed a card page.',
                'input' => 'bool',
                'warning' => 'eCheck.Net is a separate service from the gateway account and has '
                    .'its own application. Check it is live before switching this on — '
                    .'getMerchantDetails must list eCheck under paymentMethods, not just Visa and '
                    .'Mastercard. With it off, bank transfer disappears from the resident payment '
                    .'page and the housing authority portal says to contact the office.',
            ],
            'payments.card_convenience_fee_percent' => [
                'group' => 'Payment methods',
                'label' => 'Card fee (% of the payment)',
                'help' => 'A percentage of the amount, added when a resident chooses to pay by card. '
                    .'They see the figure before they confirm and it posts to their ledger as its own '
                    .'line. For example 2.9 on a $345.98 payment adds $10.03. Leave at 0 to absorb '
                    .'the processing cost instead. Applies only to card payments — a bank transfer is '
                    .'never charged a fee.',
                'input' => 'number',
                'min' => 0,
                'max' => 4,
                // Fractional. Without it the browser's default of step="1"
                // refuses 2.9, and `accepts()` refuses it a second time — a
                // percentage that can only be a whole number is not a
                // percentage anybody prices with.
                'step' => '0.01',
                // Stated once, plainly, where the decision is made. This is a
                // surcharge in card-brand terms, not a convenience fee, and
                // the difference is not cosmetic.
                'warning' => 'A percentage is a SURCHARGE under Visa and Mastercard rules, not a '
                    .'convenience fee. That means registering with the card brands in advance, a 4% '
                    .'ceiling (enforced here), and disclosure at entry and on the receipt. Debit '
                    .'cards may not be surcharged at all — this system cannot tell debit from credit '
                    .'before the payment is taken, so every card is charged the same. Take advice '
                    .'before setting this above zero.',
            ],
            'charges.post_from_period' => [
                'group' => 'Charges',
                'label' => 'Opening month (YYYY-MM)',
                'help' => 'The first month this system is the record for. Rent is never charged '
                    .'for a month before it, however far back the lease runs. Leave blank to '
                    .'charge every month from each lease start date — which on these tenancies '
                    .'means 2007 onwards. Set it to the month you went live and let the previous '
                    .'system own what came before.',
                'input' => 'text',
                'pattern' => '/^(\d{4}-(0[1-9]|1[0-2]))?$/',
                'warning' => 'Changing this does not delete anything. Moving it EARLIER will '
                    .'back-post every month you have opened up, on the next nightly run. Moving '
                    .'it later stops future posting but leaves charges already made standing — '
                    .'use hupm:ledger-open-from to move the boundary and clear behind it together.',
            ],
            'charges.holdover_from_period' => [
                'group' => 'Charges',
                'label' => 'Month-to-month start (YYYY-MM)',
                'help' => 'An active lease keeps being charged rent every month after its '
                    .'expiration date, until you end the lease. This is the first month that '
                    .'applies to: months before it are skipped, not billed. Leave blank to '
                    .'charge every month since each lease expired.',
                'input' => 'text',
                'pattern' => '/^(\d{4}-(0[1-9]|1[0-2]))?$/',
                'warning' => 'Moving this EARLIER bills every month you have opened up, on the '
                    .'next nightly run, to every tenant whose lease has expired. To stop charging '
                    .'one tenant, end their lease instead.',
            ],
            'payments.echeck_fee_percent' => [
                'group' => 'Payment methods',
                'label' => 'Bank transfer fee (% of the payment)',
                'help' => 'A percentage of the amount, added when a resident pays from a bank '
                    .'account. A percentage rather than a fixed sum because that is how the '
                    .'payment provider bills it: eCheck.Net is charged as a rate of 0.75% per '
                    .'transaction, with no flat per-transaction fee. Setting this to 0.75 '
                    .'recovers what a transfer costs and no more — $7.50 on a $1,000 payment, '
                    .'50¢ on a $67 one. Leave at 0 to absorb it instead.',
                'input' => 'number',
                'min' => 0,
                // Ours, not a scheme rule. Nothing caps an ACH fee the way the
                // card brands cap a surcharge, but the cost is 0.75%: nearly
                // triple that is a stray keystroke rather than a policy.
                'max' => 2,
                'step' => '0.01',
                'warning' => 'Charged per payment, not per month. A resident paying weekly, or '
                    .'paying rent and a deposit separately, pays it each time — right if it is '
                    .'covering a cost, wrong if it reads as a penalty for paying in instalments. '
                    .'The provider also bills a $10 monthly minimum for the service whether or not '
                    .'anybody uses it, and that is not recoverable here. Never added to a housing '
                    .'authority remittance.',
            ],

            /*
             | Who can log in.
             */
            'roles.owner_enabled' => [
                'group' => 'Access',
                'label' => 'Property owners can log in',
                'help' => 'Whether owners get their own read-only view of their properties.',
                'input' => 'bool',
                'warning' => 'The owner screens are not built. Switching this on grants a role with '
                    .'nowhere to go — and what an owner may see is still an open question.',
            ],

            /*
             | Housekeeping.
             */
            'reconciliation.stale_hours' => [
                'group' => 'Operations',
                'label' => 'Warn when reconciliation is this many hours old',
                'help' => 'A reconciliation that has stopped is invisible by nature — nothing errors, '
                    .'balances just drift. This is how long before the warning appears.',
                'input' => 'number',
                'min' => 1,
                'max' => 168,
                'warning' => 'Raising this makes the system slower to tell you it has stopped talking to the bank.',
            ],
            'retention.notices_days' => [
                'group' => 'Retention',
                'label' => 'Keep notices for (days)',
                'help' => 'Zero keeps them indefinitely.',
                'input' => 'number',
                'min' => 0,
                'max' => 3650,
            ],
            'retention.tickets_days' => [
                'group' => 'Retention',
                'label' => 'Keep repair tickets for (days)',
                'help' => 'Zero keeps them indefinitely.',
                'input' => 'number',
                'min' => 0,
                'max' => 3650,
            ],
            'retention.signed_documents_days' => [
                'group' => 'Retention',
                'label' => 'Keep signed documents for (days)',
                'help' => 'Zero keeps them indefinitely. A signed agreement is evidence; think hard before setting this.',
                'input' => 'number',
                'min' => 0,
                'max' => 3650,
            ],

            /*
             | Online applications.  [WP-58]
             */
            'applications.enabled' => [
                'group' => 'Applications',
                'label' => 'Take rental applications online',
                'help' => 'Opens the application form at /apply. While off, the page says the office '
                    .'is not taking online applications yet and shows no form.',
                'input' => 'bool',
                'warning' => 'The form asks for a Social Security number and photo ID. Do not switch '
                    .'this on until the privacy notice at /privacypolicy has been published and says what '
                    .'an application collects and why.',
            ],
            'applications.retention_days' => [
                'group' => 'Applications',
                'label' => 'Delete declined and withdrawn applications after (days)',
                'help' => 'Blank keeps them indefinitely. When set, a nightly job deletes the '
                    .'application and its uploaded ID, SSN card and pay stubs once this many days '
                    .'have passed since the decision. Approved applications are never deleted by it.',
                'input' => 'text',
                'pattern' => '/^(\d{1,5})?$/',
                'warning' => 'Kept indefinitely, copies of photo ID and Social Security cards only '
                    .'accumulate. Ask the attorney how long a decision needs to stay defensible.',
            ],

            /*
             | The affiliate programme.  [WP-60…63, D-37, D-38]
             */
            'affiliates.default_commission' => [
                'group' => 'Affiliates',
                'label' => 'Standard commission per referral ($)',
                'help' => 'Filled in when you approve or add an affiliate, and shown on the public '
                    .'affiliate page. You can give any affiliate a different amount on their page. '
                    .'Changing this does not change what existing affiliates are paid.',
                'input' => 'number',
                'min' => 1,
                'max' => 10000,
                'step' => '0.01',
            ],
            'affiliates.registration_open' => [
                'group' => 'Affiliates',
                'label' => 'Take new affiliate sign-ups',
                'help' => 'Opens the sign-up form at /affiliate-program. While off, the page says sign-ups '
                    .'are closed. Existing affiliates are not affected.',
                'input' => 'bool',
            ],
            'affiliates.minimum_withdrawal' => [
                'group' => 'Affiliates',
                'label' => 'Smallest withdrawal ($)',
                'help' => 'An affiliate cannot ask to be paid less than this, so the office is not writing '
                    .'a check for every small amount.',
                'input' => 'number',
                'min' => 1,
                'max' => 10000,
                'step' => '0.01',
            ],
            'affiliates.referral_cookie_days' => [
                'group' => 'Affiliates',
                'label' => 'Referral link remembered for (days)',
                'help' => 'How long after somebody opens an affiliate\'s link an application they start '
                    .'in the same browser is still credited to that affiliate.',
                'input' => 'number',
                'min' => 1,
                'max' => 365,
            ],
        ];
    }

    public function has(string $key): bool
    {
        return array_key_exists($key, $this->all());
    }

    /** @return array{group: string, label: string, help: string, input: string, options?: array<string, string>, min?: int, max?: int, warning?: string}|null */
    public function describe(string $key): ?array
    {
        return $this->all()[$key] ?? null;
    }

    /**
     * Is this a value the application will accept for this key?
     *
     * The same check the screen renders from, so a hand-crafted form post
     * cannot set something the dropdown would not have offered.
     */
    public function accepts(string $key, string $value): bool
    {
        $spec = $this->describe($key);

        if ($spec === null) {
            return false;
        }

        return match ($spec['input']) {
            'select' => array_key_exists($value, $spec['options'] ?? []),
            'bool' => in_array($value, ['true', 'false'], true),
            'number' => $this->acceptsNumber($value, $spec),
            // Long-form copy for the public site. The column is TEXT, but a
            // ceiling still applies — a settings row is not a document store.
            'textarea' => mb_strlen($value) <= ($spec['max'] ?? 5000),
            // Free text still has a ceiling; the column is not unbounded. A
            // spec may also declare a `pattern`, for the settings whose shape
            // matters more than their length — a month that is not a month
            // would be read by the charge engine, not by a person.
            default => mb_strlen($value) <= 255
                && (! isset($spec['pattern']) || preg_match($spec['pattern'], $value) === 1),
        };
    }

    /**
     * A numeric setting, whole or fractional.
     *
     * A setting is integer-only unless it declares a fractional `step`. That
     * keeps `delinquency.trigger_day` and the rest exactly as strict as they
     * were — "the 5.5th of the month" is not a date — while letting the card
     * fee be the 2.9% that card processing actually costs.
     *
     * **Compared as a scaled integer, never a float.** This value becomes money
     * the moment it is applied to a payment, and 2.9 is not exactly
     * representable in binary floating point (I-10). Parsed the same way
     * `Money::fromString()` parses a decimal string: whole part times the
     * scale, plus a zero-padded fraction.
     *
     * @param  array<string, mixed>  $spec
     */
    private function acceptsNumber(string $value, array $spec): bool
    {
        $decimals = $this->decimalsAllowedBy($spec);

        $pattern = $decimals === 0
            ? '/^\d{1,9}$/'
            : '/^\d{1,9}(\.\d{1,'.$decimals.'})?$/';

        if (! preg_match($pattern, $value)) {
            return false;
        }

        $scale = 10 ** $decimals;
        [$whole, $fraction] = array_pad(explode('.', $value, 2), 2, '');

        $scaled = (int) $whole * $scale + (int) str_pad($fraction, $decimals, '0');

        return $scaled >= ($spec['min'] ?? 0) * $scale
            && $scaled <= ($spec['max'] ?? PHP_INT_MAX / $scale) * $scale;
    }

    /**
     * How many decimal places this setting's `step` permits.
     *
     * Read from the step rather than configured separately, so the number the
     * form offers and the number the server accepts cannot disagree — which is
     * the failure this whole method exists to fix.
     *
     * @param  array<string, mixed>  $spec
     */
    private function decimalsAllowedBy(array $spec): int
    {
        $step = (string) ($spec['step'] ?? '1');

        return str_contains($step, '.')
            ? strlen(rtrim(explode('.', $step, 2)[1], '0'))
            : 0;
    }
}
