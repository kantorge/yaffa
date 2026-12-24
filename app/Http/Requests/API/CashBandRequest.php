<?php

namespace App\Http\Requests\API;

use App\Models\Account;
use App\Models\AccountEntity;
use Illuminate\Foundation\Http\FormRequest;

class CashBandRequest extends FormRequest
{
    /** The largest whole number that fits DECIMAL(30,10) */
    private const string LIMIT = '99999999999999999999';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * Both values or neither: sending both as null clears the band. The range depends on how the
     * cash plan treats the account: 0 ≤ min ≤ max normally, min ≤ max = 0 for a credit line, and
     * only clearing for an account the cash plan doesn't review.
     *
     * @return array<string, array<int, mixed>>
     */
    public function rules(): array
    {
        $accountEntity = $this->route('accountEntity');
        $account = $accountEntity instanceof AccountEntity && $accountEntity->config instanceof Account ? $accountEntity->config : null;

        if ($account !== null && !$account->isCashPlanIncluded()) {
            return [
                'min' => ['present', 'prohibited'],
                'max' => ['present', 'prohibited'],
            ];
        }

        $common = ['present', 'nullable', 'numeric', 'decimal:0,10'];
        if ($account?->isCashPlanCreditLine()) {
            return [
                'min' => [...$common, 'min:-' . self::LIMIT, 'max:0', 'required_with:max', 'lte:max'],
                'max' => [...$common, 'min:0', 'max:0', 'required_with:min'],
            ];
        }

        return [
            'min' => [...$common, 'min:0', 'max:' . self::LIMIT, 'required_with:max', 'lte:max'],
            'max' => [...$common, 'min:0', 'max:' . self::LIMIT, 'required_with:min'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'min.prohibited' => __('The cash plan does not review this account, so it has no band.'),
            'max.prohibited' => __('The cash plan does not review this account, so it has no band.'),
        ];
    }
}
