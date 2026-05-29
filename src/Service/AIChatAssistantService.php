<?php

namespace App\Service;

use App\Entity\User;

class AIChatAssistantService
{
    /**
     * Answers general platform questions, explains error states, and offers navigation routes.
     *
     * @return array{
     *   response_text: string,
     *   navigation_target: string|null,
     *   navigation_label: string|null
     * }
     */
    public function answer(string $message, ?User $user = null): array
    {
        $normalized = mb_strtolower(trim($message));
        $roles = $user ? $user->getRoles() : [];

        // --- Tunisian Dialect Appointment Quick Booking NLP ---
        // Supports both Latin transliteration (n7eb, youja3) and Arabic script (نحب, يوجع, موعد)
        $isTunisianArabic = $this->matchesAny($normalized, ['نحب', 'نقيد', 'يوجع', 'توجع', 'موعد', 'رانديفو', 'طبيب', 'دكتور']);
        $isTunisianLatin = $this->matchesAny($normalized, ['n7eb', 'n9ayed', 'youja3', 'touja3', 'm3a 1', 'm3a 0', 'm3a 2']);

        if ($isTunisianArabic || $isTunisianLatin) {
            $docName = 'Unassigned';
            if (str_contains($normalized, 'oussema') || str_contains($normalized, 'hmida') || str_contains($normalized, 'أسامة') || str_contains($normalized, 'اسامة') || str_contains($normalized, 'حميدة') || str_contains($normalized, 'وسما') || str_contains($normalized, 'حميد') || str_contains($normalized, 'وسامة')) {
                $docName = 'Oussema Hmida';
            }

            $time = '15:00';
            if (preg_match('/(\d{2}:\d{2})/', $normalized, $matches)) {
                $time = $matches[1];
            } elseif (preg_match('/m3a\s+(\d{1,2})/', $normalized, $matches)) {
                $time = sprintf('%02d:00', $matches[1]);
            } elseif (str_contains($normalized, 'خمسة') || str_contains($normalized, 'الخمسة') || str_contains($normalized, '5')) {
                $time = '17:00';
            } elseif (str_contains($normalized, 'ستة') || str_contains($normalized, 'الستة') || str_contains($normalized, '6')) {
                $time = '18:00';
            } elseif (str_contains($normalized, 'ربعة') || str_contains($normalized, 'الربعة') || str_contains($normalized, '4')) {
                $time = '16:00';
            } elseif (str_contains($normalized, 'ثلاثة') || str_contains($normalized, 'الثلاثة') || str_contains($normalized, '3')) {
                $time = '15:00';
            }

            $date = (new \DateTime('+1 day'))->format('Y-m-d');
            if (preg_match('/(?:نهار|nhar)\s+(\d+)/u', $normalized, $matches)) {
                $day = intval($matches[1]);
                $now = new \DateTime();
                $date = sprintf('%s-%s-%02d', $now->format('Y'), $now->format('m'), $day);
            } elseif (str_contains($normalized, '2026')) {
                $date = '2026-05-10';
            }

            $symptom = 'Consultation générale';
            $description = 'Demande par assistant dialectal';
            
            if (str_contains($normalized, '9albi') || str_contains($normalized, 'قلبي')) {
                $symptom = 'Cardiologie (Douleur thoracique)';
                $description = 'Anomalie cardiaque - 9albi youja3 fiya / قلبي يوجع فيا';
            } elseif (str_contains($normalized, 'rassi') || str_contains($normalized, 'راسي')) {
                $symptom = 'Neurologie (Céphalées)';
                $description = 'rassi youja3 / راسي يوجع فيا';
            }

            $params = http_build_query([
                'doctor_name' => $docName,
                'date' => $date,
                'time' => $time,
                'symptoms' => $symptom,
                'description' => $description
            ]);

            return [
                'response_text' => sprintf(
                    "🇹🇳 **SmartCare Voice & Dialect Assistant :**\n\n" .
                    "🎉 **Mabrouk!** El rendez-vous mte3ek t9ayed tawa fil base de données mte3na m3a Dr. **%s** !\n\n" .
                    "📅 **Nharek :** %s\n" .
                    "⏰ **M3a :** %s\n" .
                    "🏥 **Symptômes :** %s\n\n" .
                    "💡 *Tnajem tchouf el rendez-vous mte3ek tawa fil liste mte3ek !*",
                    $docName,
                    (new \DateTime($date))->format('d/m/Y'),
                    $time,
                    $symptom
                ),
                'navigation_target' => '/appointments',
                'navigation_label' => '📅 Consulter mes RDV',
                'action_type' => 'create_appointment',
                'appointment_data' => [
                    'doctor_name' => $docName,
                    'date' => $date,
                    'time' => $time,
                    'symptoms' => $symptom,
                    'description' => $description
                ]
            ];
        }

        if ($this->matchesAny($normalized, ['bonjour', 'salut', 'hello', 'hi', 'aide', 'help', 'qui es-tu', 'aslema', 'aslma', 'slm', 'slema', 'ahla', 'السلام', 'أهلا', 'عالسلامة'])) {
            $name = $user ? $user->getFirstName() : 'visiteur';
            return [
                'response_text' => sprintf(
                    "👋 **Bonjour / عالسلامة %s !**\n\n" .
                    "Je suis le **SmartCare Copilot 🤖**. Je suis là pour vous guider.\n" .
                    "أنا المساعد الذكي متاعك، نجم نعاونك ونجاوبك على أسئلتك بكل لغة.\n\n" .
                    "**💡 Exemples / أمثلة :**\n" .
                    "👉 *« Comment prendre un rendez-vous ? (كيفاش ناخو رانديفو؟) »*\n" .
                    "👉 *« Où est mon dossier médical ? »*\n" .
                    "👉 *« N7eb n9ayed rendez-vous m3a Dr. Oussema ghoddwa »*",
                    $name
                ),
                'navigation_target' => null,
                'navigation_label' => null
            ];
        }
        
        // --- Smart Navigation & Platform Guidance ---
        // Trigger for "How to" questions in Tunisian dialect
        $isAskingHow = $this->matchesAny($normalized, ['kifesh', 'kifech', 'kifèch', 'كيفاش', 'chneya', 'chnouwa', 'chnowa', 'شنوة', 'شنيا']);
        $isAskingForAppointment = $this->matchesAny($normalized, ['appointment', 'rendez-vous', 'rdv', 'book', 'prendre rdv', 'planifier', 'nakhou', 'na5ou', 'نأخذ', 'ناخذ']);
        
        if ($isAskingForAppointment) {
            return [
                'response_text' => "💡 **Comment prendre rendez-vous / كيفاش تبرمج موعد :**\n\n" .
                    "🌟 **En Français :**\n" .
                    "1. Cliquez sur **Prendre RDV** dans le menu de gauche.\n" .
                    "2. Sélectionnez votre médecin et le créneau horaire.\n" .
                    "3. Validez votre demande.\n\n" .
                    "🇹🇳 **بالتونسي :**\n" .
                    "1. أنقر على الزر **Prendre RDV** في القائمة.\n" .
                    "2. اختار الطبيب متاعك، النهار، والوقت اللي يساعدك.\n" .
                    "3. أكتب شنية تحس و انزل تسجيل، ساهلة الحكاية!\n\n" .
                    "👉 *Je peux vous y amener directement ! / نجم نهزك غادي ديريكت !*",
                'navigation_target' => '/appointments/new',
                'navigation_label' => '📅 Prendre un Rendez-vous / خوذ موعد'
            ];
        }

        if ($this->matchesAny($normalized, ['dossier', 'dossier medical', 'record', 'medical record', 'historique', 'ordonnance', 'prescription', 'malaf', 'ملف'])) {
            if (in_array('ROLE_PATIENT', $roles, true)) {
                return [
                    'response_text' => "📂 **Votre Dossier Médical / ملفك الطبي :**\n\n" .
                        "**Fr:** Accédez à tous vos rapports, analyses et ordonnances en toute sécurité.\n" .
                        "**Tn:** أرجع لأوراقك الطبية، تحاليلك، والتصاور متاعك المحفوظة بأمان في سيستام المصحة.\n\n" .
                        "👉 *Cliquez ci-dessous pour l'ouvrir / أنقر هنا باش تحل الدوسي متاعك*",
                    'navigation_target' => '/patient/care/my-health',
                    'navigation_label' => '📂 Ouvrir mon dossier / حل الدوسي'
                ];
            }
            return [
                'response_text' => "Les dossiers médicaux des patients sont gérés directement sous la rubrique **Patients**.\n(تلقى ملفات المرضى في قسم المرضى بالنسبة للطاقم الطبي).",
                'navigation_target' => '/admin/patients',
                'navigation_label' => 'Gérer les Patients / إدارة المرضى'
            ];
        }

        if ($this->matchesAny($normalized, ['journal', 'journal sante', 'wellness', 'journal de bord'])) {
            return [
                'response_text' => "Le **Journal de santé** vous permet de consigner vos relevés quotidiens (rythme cardiaque, symptômes, notes de bien-être) afin que votre médecin puisse suivre l'évolution de votre état en temps réel.",
                'navigation_target' => '/patient/care/add-journal',
                'navigation_label' => 'Ouvrir mon Journal de santé'
            ];
        }

        if ($this->matchesAny($normalized, ['dashboard', 'tableau de bord', 'accueil', 'home'])) {
            return [
                'response_text' => "Je vous redirige vers votre tableau de bord principal pour afficher vos statistiques et vos tâches en cours.",
                'navigation_target' => '/',
                'navigation_label' => 'Aller à l\'accueil'
            ];
        }

        if ($this->matchesAny($normalized, ['message', 'messagerie', 'chat', 'boite', 'inbox', 'contacter'])) {
            return [
                'response_text' => "Pour échanger avec l'équipe médicale, accédez à la **Messagerie** sécurisée. Vous pourrez y rédiger et lire des messages chiffrés.",
                'navigation_target' => '/messages/inbox',
                'navigation_label' => 'Ouvrir la Messagerie'
            ];
        }

        if ($this->matchesAny($normalized, ['facture', 'bill', 'payment', 'cnam', 'remboursement'])) {
            return [
                'response_text' => "Vos factures de soins et remboursements CNAM sont regroupés dans la section **Mes Factures** pour un suivi transparent de vos prises en charge.",
                'navigation_target' => '/payment/cnam/completed-bills',
                'navigation_label' => 'Consulter mes Factures'
            ];
        }

        // --- Error Explaining ---
        if ($this->matchesAny($normalized, ['erreur', 'conflit', 'bloque', 'impossible', 'why can\'t', 'error', 'conflict', 'refuse'])) {
            return [
                'response_text' => "⚠️ **Explication des règles de validation de SmartCare :**\n\n" .
                    "Si le système refuse de valider une action ou un rendez-vous, cela est généralement dû à l'une de ces règles d'intégrité :\n\n" .
                    "1. **Conflit d'horaire :** Le médecin sélectionné a déjà un rendez-vous confirmé sur le même créneau.\n" .
                    "2. **Date dans le passé :** Les rendez-vous ne peuvent être pris que pour aujourd'hui ou des dates futures.\n" .
                    "3. **Format du téléphone :** Le numéro de téléphone saisi doit être valide (8 chiffres tunisiens commençant par 2, 4, 5, 7, 9).\n" .
                    "4. **Champs requis :** Assurez-vous d'avoir rempli la description ou les symptômes requis.\n\n" .
                    "Si le problème persiste, n'hésitez pas à contacter le secrétariat via la messagerie.",
                'navigation_target' => null,
                'navigation_label' => null
            ];
        }

        // --- Staff-specific Navigation Help ---
        if ($this->matchesAny($normalized, ['doctor', 'medecin', 'specialite', 'service', 'admin', 'trust'])) {
            if (in_array('ROLE_ADMIN', $roles, true)) {
                return [
                    'response_text' => "En tant qu'administrateur, vous disposez d'un tableau de bord de confiance IA unique permettant d'analyser la fiabilité des praticiens, de détecter le partage de compte ou les anomalies de licences.",
                    'navigation_target' => '/admin/trust',
                    'navigation_label' => 'Ouvrir le Tableau de Confiance IA'
                ];
            }
            return [
                'response_text' => "Les médecins de la plateforme sont affectés à des services spécialisés (Cardiologie, Neurologie, etc.). Vous pouvez consulter leurs profils lors de la prise de rendez-vous.",
                'navigation_target' => '/appointments/new',
                'navigation_label' => 'Prendre Rendez-vous'
            ];
        }

        // --- Default Conversational Fallback ---
        return [
            'response_text' => "Je comprends votre intérêt ! Malheureusement, je n'ai pas bien compris cette demande.\n" .
                "مفهمتش طلبك بالباهي، تنجم تعاود تسألني بطريقة أخرى ؟\n\n" .
                "💡 **Commandes / الحاجات اللي انجم نعملهم :**\n" .
                "- **« rdv »** أو **« nakhou »** : باش تاخو موعد.\n" .
                "- **« dossier »** أو **« malaf »** : لفتح الملف الطبي.\n" .
                "- **« messagerie »** : باش تبعث ميساج.\n" .
                "- **« kifesh »** أو **« comment »** : باش تفهم كيفاش تمشي الحاجة.",
            'navigation_target' => null,
            'navigation_label' => null
        ];
    }

    private function matchesAny(string $haystack, array $keywords): bool
    {
        foreach ($keywords as $keyword) {
            if (str_contains($haystack, $keyword)) {
                return true;
            }
        }
        return false;
    }
}
