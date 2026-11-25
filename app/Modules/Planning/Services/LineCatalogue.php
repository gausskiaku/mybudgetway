<?php

namespace App\Modules\Planning\Services;

/**
 * Common budget lines, grouped, for building a plan quickly (onboarding and
 * "+ Add lines" in Planning). Names live in lang/{fr,en}/catalogue.php.
 *
 * item => [icon, essential, frequency (monthly | annual), kind (expense | savings), checked by default]
 */
final class LineCatalogue
{
    public const GROUPS = [
        'housing' => [
            'rent' => ['home', true, 'monthly', 'expense', true],
            'property_tax' => ['home', true, 'annual', 'expense', false],
            'home_insurance' => ['shield', true, 'monthly', 'expense', true],
            'condo_fees' => ['home', true, 'monthly', 'expense', false],
            'home_maintenance' => ['tool', false, 'monthly', 'expense', false],
        ],
        'utilities' => [
            'electricity' => ['bolt', true, 'monthly', 'expense', true],
            'heating' => ['bolt', true, 'monthly', 'expense', false],
            'water' => ['bolt', true, 'monthly', 'expense', false],
            'internet' => ['wifi', true, 'monthly', 'expense', true],
            'mobile_phone' => ['phone', true, 'monthly', 'expense', true],
        ],
        'transport' => [
            'car_loan' => ['car', true, 'monthly', 'expense', false],
            'car_insurance' => ['shield', true, 'monthly', 'expense', false],
            'fuel' => ['car', true, 'monthly', 'expense', true],
            'car_maintenance' => ['tool', false, 'monthly', 'expense', false],
            'registration' => ['car', true, 'annual', 'expense', false],
            'public_transit' => ['car', true, 'monthly', 'expense', false],
            'parking' => ['car', false, 'monthly', 'expense', false],
        ],
        'food' => [
            'groceries' => ['cart', true, 'monthly', 'expense', true],
            'restaurants' => ['utensils', false, 'monthly', 'expense', true],
            'coffee' => ['utensils', false, 'monthly', 'expense', false],
        ],
        'family' => [
            'childcare' => ['child', true, 'monthly', 'expense', false],
            'school' => ['book', true, 'monthly', 'expense', false],
            'kids_activities' => ['child', false, 'monthly', 'expense', false],
            'child_support' => ['child', true, 'monthly', 'expense', false],
        ],
        'health' => [
            'health_insurance' => ['heart', true, 'monthly', 'expense', false],
            'pharmacy' => ['heart', true, 'monthly', 'expense', true],
            'dental' => ['heart', true, 'annual', 'expense', false],
            'optical' => ['heart', true, 'annual', 'expense', false],
        ],
        'personal' => [
            'clothing' => ['shirt', false, 'monthly', 'expense', true],
            'haircare' => ['shirt', false, 'monthly', 'expense', false],
            'personal_allowance' => ['wallet', false, 'monthly', 'expense', false],
        ],
        'leisure' => [
            'subscriptions' => ['film', false, 'monthly', 'expense', true],
            'outings' => ['film', false, 'monthly', 'expense', false],
            'sports' => ['heart', false, 'monthly', 'expense', false],
            'hobbies' => ['film', false, 'monthly', 'expense', false],
            'travel' => ['plane', false, 'annual', 'expense', false],
        ],
        'finance' => [
            'credit_card' => ['wallet', true, 'monthly', 'expense', false],
            'loans' => ['wallet', true, 'monthly', 'expense', false],
            'bank_fees' => ['wallet', true, 'monthly', 'expense', false],
            'taxes' => ['wallet', true, 'annual', 'expense', false],
        ],
        'giving' => [
            'donations' => ['gift', false, 'monthly', 'expense', false],
            'gifts' => ['gift', false, 'annual', 'expense', false],
            'family_support' => ['gift', false, 'monthly', 'expense', false],
        ],
        'savings' => [
            'emergency_fund' => ['piggy', true, 'monthly', 'savings', true],
            'retirement' => ['piggy', false, 'monthly', 'savings', false],
            'education_savings' => ['piggy', false, 'monthly', 'savings', false],
            'projects' => ['piggy', false, 'monthly', 'savings', false],
        ],
        'pets' => [
            'pets' => ['paw', false, 'monthly', 'expense', false],
        ],
        'misc' => [
            'unexpected' => ['dots', false, 'monthly', 'expense', true],
        ],
    ];

    /**
     * @return array{0: string, 1: bool, 2: string, 3: string, 4: bool}|null
     */
    public static function item(string $key): ?array
    {
        foreach (self::GROUPS as $items) {
            if (isset($items[$key])) {
                return $items[$key];
            }
        }

        return null;
    }
}
