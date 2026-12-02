<?php

namespace App\Http\Requests;

use App\Enums\RefundReason;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rules\Enum;

class ManualRefundRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            // Legkisebb pénznemegység, ugyanaz a mértékegység, mint az
            // Invoice.total (lásd VoluntaryRefundService::refundCurrentPeriod() - a saját
            // adatbázisunkban és a Stripe felé küldött összeg is ugyanezt a
            // konvenciót követi, nincs /100 átváltás).
            'amount' => 'required|integer|min:1',
            // Szabad szöveges support-indoklás (belső jegyzet) - NEM
            // ugyanaz, mint a strukturált 'refund_reason' - lásd
            // /admin/docs/refund-policy 6. szakasz.
            'reason' => 'required|string|max:1000',
            // Strukturált kategória (App\Enums\RefundReason) - a
            // refunds.reason oszlopba kerül, audit/riport célra. Az
            // AdminRefundController itt SZÁNDÉKOSAN nem futtatja a
            // RefundPolicyResolver-t az összeg kiszámolására - az amount
            // mező marad az admin diszkrecionális döntése (lásd
            // /admin/docs/refund-policy 5.1 szakasza).
            'refund_reason' => ['required', new Enum(RefundReason::class)],
            // Az AdminRefundController::calculate() (statutory "Számítás" gomb)
            // tölti ki JS-ből, ha az admin ténylegesen lefuttatta a
            // RefundPolicyResolver-t - lásd store() docblockja. A mező a
            // formban ALAPÉRTELMEZETTEN ÜRES STRING-ként submitolódik (nem
            // null), ezért itt SZÁNDÉKOSAN nincs Enum-validáció - a
            // store() a RefundRuleCode::tryFrom()-mal biztonságosan kezeli
            // az üres/érvénytelen értéket is (ADMIN_DISCRETIONARY fallback).
            'computed_rule_code' => ['nullable', 'string', 'max:64'],
            // A "Számítás"-hoz használt joghatóság (a nézet a RefundPolicyResolver
            // alapértékével tölti elő, az admin felülírhatja) - ezt rögzíti a
            // refunds sor, hogy a jurisdiction_* mezők és a computed_rule_code
            // ugyanarra a joghatóságra vonatkozzanak. Üresen a számla fiókjának
            // alapértéke (lásd AdminRefundController::store()).
            'jurisdiction_country' => ['nullable', 'string', 'size:2'],
            'jurisdiction_state' => ['nullable', 'string', 'size:2'],
            'refund_token' => 'required|uuid',
        ];
    }
}
