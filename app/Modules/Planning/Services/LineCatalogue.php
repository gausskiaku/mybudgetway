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
            // Never pre-checked: an emergency fund needs a real target (3 months of essentials).
            'emergency_fund' => ['piggy', true, 'monthly', 'savings', false],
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
     * The default categories (DefaultCategories::SET) a catalogue item
     * probably duplicates: "Rent" is probably already planned as "Housing".
     */
    public const MATCHES = [
        'rent' => ['housing'], 'property_tax' => ['housing'], 'condo_fees' => ['housing'], 'home_maintenance' => ['housing'],
        'home_insurance' => ['insurance'], 'car_insurance' => ['insurance', 'transportation'], 'health_insurance' => ['insurance', 'health'],
        'electricity' => ['utilities'], 'heating' => ['utilities'], 'water' => ['utilities'],
        'internet' => ['internet_phone'], 'mobile_phone' => ['internet_phone'],
        'car_loan' => ['transportation'], 'fuel' => ['transportation'], 'car_maintenance' => ['transportation'], 'registration' => ['transportation'],
        'public_transit' => ['transportation'], 'parking' => ['transportation'],
        'coffee' => ['restaurants'],
        'childcare' => ['children'], 'school' => ['children'], 'kids_activities' => ['children'], 'child_support' => ['children'],
        'pharmacy' => ['health'], 'dental' => ['health'], 'optical' => ['health'],
        'haircare' => ['clothing'], 'personal_allowance' => ['personal_amount'],
        'subscriptions' => ['entertainment'], 'outings' => ['entertainment'], 'sports' => ['entertainment'], 'hobbies' => ['entertainment'],
    ];

    /**
     * Words (FR / EN, lower case, no accents) that identify an item in the
     * name of a category the user created or renamed.
     */
    public const SYNONYMS = [
        'rent' => ['loyer', 'hypotheque', 'logement', 'rent', 'mortgage', 'housing'],
        'property_tax' => ['taxe fonciere', 'taxes foncieres', 'property tax'],
        'home_insurance' => ['assurance habitation', 'home insurance'],
        'condo_fees' => ['copropriete', 'condo'],
        'electricity' => ['electricite', 'electricity', 'hydro'],
        'heating' => ['chauffage', 'gaz', 'heating'],
        'water' => ['eau', 'water'],
        'internet' => ['internet', 'wifi'],
        'mobile_phone' => ['telephone', 'mobile', 'cellulaire', 'phone'],
        'car_loan' => ['pret auto', 'location auto', 'car loan', 'lease'],
        'car_insurance' => ['assurance auto', 'car insurance'],
        'fuel' => ['essence', 'carburant', 'fuel', 'gas'],
        'groceries' => ['epicerie', 'courses', 'alimentation', 'groceries', 'grocery'],
        'restaurants' => ['restaurant'],
        'childcare' => ['garde', 'creche', 'garderie', 'childcare', 'daycare'],
        'school' => ['ecole', 'scolarite', 'school'],
        'health_insurance' => ['assurance sante', 'mutuelle', 'health insurance'],
        'pharmacy' => ['pharmacie', 'pharmacy'],
        'clothing' => ['vetement', 'clothing', 'clothes'],
        'subscriptions' => ['abonnement', 'streaming', 'subscription'],
        'outings' => ['sortie', 'outing'],
        'sports' => ['sport', 'gym'],
        'travel' => ['voyage', 'vacances', 'travel', 'holiday'],
        'credit_card' => ['carte de credit', 'credit card'],
        'loans' => ['pret', 'credit', 'loan'],
        'bank_fees' => ['frais bancaires', 'bank fees'],
        'taxes' => ['impot', 'taxes', 'tax'],
        'donations' => ['don', 'donation', 'charity'],
        'gifts' => ['cadeau', 'gift'],
        'pets' => ['animal', 'animaux', 'chien', 'chat', 'veterinaire', 'pet', 'dog', 'cat', 'vet'],
        'unexpected' => ['imprevu', 'unexpected'],
    ];

    public static function normalize(string $text): string
    {
        $text = mb_strtolower(trim($text));
        // Remove accents (é → e) without depending on the iconv locale.
        if (class_exists(\Normalizer::class)) {
            $text = preg_replace('/\p{Mn}+/u', '', (string) \Normalizer::normalize($text, \Normalizer::FORM_D));
        }
        $text = strtr($text, ['’' => ' ', 'œ' => 'oe', 'æ' => 'ae', 'ß' => 'ss']);

        return trim((string) preg_replace('/[^a-z0-9]+/', ' ', $text));
    }

    /**
     * The existing category this item probably duplicates (its name), or null.
     *
     * @param  iterable<object{system_key: ?string, name: string}>  $categories  active top-level expense categories, display names
     */
    public static function probableMatch(string $key, iterable $categories): ?string
    {
        $words = self::SYNONYMS[$key] ?? [];
        foreach ($categories as $c) {
            if ($c->system_key !== null && in_array($c->system_key, self::MATCHES[$key] ?? [], true)) {
                return $c->name;
            }
            $name = ' '.self::normalize($c->name).' ';
            foreach ($words as $w) {
                if (str_contains($name, ' '.$w.' ') || str_contains($name, ' '.$w.'s ')) {
                    return $c->name;
                }
            }
        }

        return null;
    }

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
