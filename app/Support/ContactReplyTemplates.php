<?php

namespace App\Support;

/**
 * Modèles de réponse aux messages de contact, en français et en anglais.
 * :domain est remplacé par le domaine de l'adresse, :signature par le
 * prénom de l'administrateur.
 */
final class ContactReplyTemplates
{
    /** @var array<string, array{label: string, fr: string, en: string}> */
    public const ALL = [
        'teacher_verified' => [
            'label' => 'Vérification prof faite',
            'fr' => "Bonjour,\n\nVotre compte Meriz a maintenant le rôle prof. Reconnectez-vous, puis ouvrez « Mes classes » pour créer une classe et inviter vos élèves avec son code.\n\nBonne séance,\n:signature, pour Meriz",
            'en' => "Hello,\n\nYour Meriz account now has the teacher role. Sign in again, then open “My classes” to create a class and invite your students with its code.\n\nEnjoy your lesson,\n:signature, for Meriz",
        ],
        'domain_added' => [
            'label' => 'Domaine ajouté',
            'fr' => "Bonjour,\n\nLe domaine :domain est maintenant reconnu comme une adresse d’établissement. Dans votre profil Meriz, choisissez Professeur et confirmez votre adresse : l’espace professeur s’active tout seul.\n\nBonne séance,\n:signature, pour Meriz",
            'en' => "Hello,\n\nThe domain :domain is now recognised as a school address. In your Meriz profile, choose Teacher and confirm your address: the teacher space switches on by itself.\n\nEnjoy your lesson,\n:signature, for Meriz",
        ],
        'bug_received' => [
            'label' => 'Problème reçu',
            'fr' => "Bonjour,\n\nMerci pour le signalement. Je reproduis le problème et je vous écris dès qu’il est corrigé.\n\n:signature, pour Meriz",
            'en' => "Hello,\n\nThank you for the report. I am reproducing the problem and will write to you as soon as it is fixed.\n\n:signature, for Meriz",
        ],
        'thanks' => [
            'label' => 'Merci',
            'fr' => "Bonjour,\n\nMerci pour votre message.\n\n:signature, pour Meriz",
            'en' => "Hello,\n\nThank you for your message.\n\n:signature, for Meriz",
        ],
    ];

    /** @return array<string, string> */
    public static function options(): array
    {
        return array_map(fn (array $template) => $template['label'], self::ALL);
    }

    public static function render(string $key, string $locale, string $domain, string $signature): ?string
    {
        $template = self::ALL[$key][$locale === 'en' ? 'en' : 'fr'] ?? null;

        return $template === null ? null : strtr($template, [':domain' => $domain, ':signature' => $signature]);
    }
}
