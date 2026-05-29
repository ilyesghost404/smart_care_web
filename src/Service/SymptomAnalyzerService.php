<?php

namespace App\Service;

/**
 * Rule-based symptom analyzer that maps patient-reported symptoms
 * to medical specializations and urgency levels.
 */
class SymptomAnalyzerService
{
    /**
     * Symptom keyword → specialization mapping with urgency weights.
     * Each entry: 'keyword' => ['specialization', 'reason', urgency_weight]
     */
    private const SYMPTOM_MAP = [
        // --- Cardiologie (Urgence haute) ---
        'poitrine'       => ['Cardiologie', 'Douleur thoracique détectée — consultation cardiologique recommandée.', 8],
        'thorax'         => ['Cardiologie', 'Douleur thoracique détectée — consultation cardiologique recommandée.', 8],
        'coeur'          => ['Cardiologie', 'Symptôme cardiaque signalé — évaluation cardiologique nécessaire.', 7],
        'palpitations'   => ['Cardiologie', 'Palpitations signalées — bilan cardiaque recommandé.', 6],
        'essoufflement'  => ['Cardiologie', 'Essoufflement signalé — peut nécessiter un bilan cardiaque ou pneumologique.', 7],
        'souffle'        => ['Cardiologie', 'Difficultés respiratoires — évaluation recommandée.', 6],
        'chest'          => ['Cardiologie', 'Chest pain detected — cardiological evaluation recommended.', 8],
        'heart'          => ['Cardiologie', 'Cardiac symptom reported — cardiological evaluation needed.', 7],
        'sadri'          => ['Cardiologie', 'Wje3a fi sdar — lazmek tichouf tbib 9alb.', 8],
        'sedri'          => ['Cardiologie', 'Wje3a fi sdar — lazmek tichouf tbib 9alb.', 8],
        'صدري'           => ['Cardiologie', 'وجع في الصدر - يجب استشارة طبيب قلب.', 8],

        // --- Neurologie ---
        'tête'           => ['Neurologie', 'Céphalées signalées — consultation neurologique recommandée.', 4],
        'migraine'       => ['Neurologie', 'Migraine récurrente — suivi neurologique conseillé.', 5],
        'vertige'        => ['Neurologie', 'Vertiges signalés — bilan neurologique nécessaire.', 5],
        'vertiges'       => ['Neurologie', 'Vertiges signalés — bilan neurologique nécessaire.', 5],
        'évanouissement' => ['Neurologie', 'Perte de connaissance — consultation urgente recommandée.', 8],
        'convulsions'    => ['Neurologie', 'Convulsions signalées — consultation neurologique URGENTE.', 9],
        'engourdissement'=> ['Neurologie', 'Engourdissement signalé — évaluation neurologique recommandée.', 6],
        'paralysie'      => ['Neurologie', 'Paralysie signalée — URGENCE neurologique.', 10],
        'head'           => ['Neurologie', 'Headache reported — neurological consultation recommended.', 4],
        'rassi'          => ['Neurologie', 'Wje3a fi rasek — tbib neurologie yans7ek bich tthabet.', 4],
        'rasi'           => ['Neurologie', 'Wje3a fi rasek — tbib neurologie yans7ek bich tthabet.', 4],
        'راسي'           => ['Neurologie', 'وجع في الرأس - ننصح باستشارة طبيب أعصاب.', 4],
        'doukha'         => ['Neurologie', 'Doukha — lazmek tthabet m3a tbib أعصاب.', 5],
        'دوخة'           => ['Neurologie', 'دوخة - يجب التثبت مع طبيب أعصاب.', 5],

        // --- Pneumologie ---
        'toux'           => ['Pneumologie', 'Toux persistante — consultation pneumologique recommandée.', 3],
        'respiration'    => ['Pneumologie', 'Difficultés respiratoires — bilan pneumologique nécessaire.', 5],
        'asthme'         => ['Pneumologie', 'Symptômes asthmatiques — suivi pneumologique conseillé.', 5],
        'poumon'         => ['Pneumologie', 'Symptôme pulmonaire — consultation pneumologique recommandée.', 5],
        'poumons'        => ['Pneumologie', 'Symptôme pulmonaire — consultation pneumologique recommandée.', 5],
        'cough'          => ['Pneumologie', 'Persistent cough — pneumological consultation recommended.', 3],
        'breath'         => ['Pneumologie', 'Breathing difficulties — pneumological check-up necessary.', 5],
        'kou7a'          => ['Pneumologie', 'Kou7a t9al9ek — lazmek tbib sdar.', 3],
        'nefes'          => ['Pneumologie', 'T9al9et fi nefes — lazmek tbib sdar.', 5],
        'كحة'            => ['Pneumologie', 'كحة مستمرة - ننصح باستشارة طبيب صدرية.', 3],

        // --- Gastro-entérologie ---
        'ventre'         => ['Gastro-entérologie', 'Douleurs abdominales — consultation gastro-entérologique recommandée.', 4],
        'estomac'        => ['Gastro-entérologie', 'Douleurs gastriques — évaluation digestive conseillée.', 4],
        'nausée'         => ['Gastro-entérologie', 'Nausées signalées — bilan gastro-entérologique recommandé.', 3],
        'nausées'        => ['Gastro-entérologie', 'Nausées signalées — bilan gastro-entérologique recommandé.', 3],
        'vomissement'    => ['Gastro-entérologie', 'Vomissements signalés — consultation digestive recommandée.', 4],
        'diarrhée'       => ['Gastro-entérologie', 'Troubles digestifs — consultation gastro-entérologique conseillée.', 3],
        'constipation'   => ['Gastro-entérologie', 'Constipation signalée — évaluation digestive recommandée.', 2],
        'abdomen'        => ['Gastro-entérologie', 'Douleurs abdominales — consultation gastro-entérologique recommandée.', 4],
        'stomach'        => ['Gastro-entérologie', 'Abdominal pain — gastro-enterological consultation recommended.', 4],
        'kerchi'         => ['Gastro-entérologie', 'Wje3a fi karch — lazmek tbib m3eda.', 4],
        'karchi'         => ['Gastro-entérologie', 'Wje3a fi karch — lazmek tbib m3eda.', 4],
        'كرشي'           => ['Gastro-entérologie', 'وجع في المعدة - ننصح باستشارة طبيب جهاز هضمي.', 4],

        // --- Dermatologie ---
        'peau'           => ['Dermatologie', 'Problème cutané signalé — consultation dermatologique recommandée.', 2],
        'bouton'         => ['Dermatologie', 'Éruption cutanée — consultation dermatologique conseillée.', 2],
        'boutons'        => ['Dermatologie', 'Éruption cutanée — consultation dermatologique conseillée.', 2],
        'démangeaison'   => ['Dermatologie', 'Démangeaisons signalées — bilan dermatologique recommandé.', 2],
        'rougeur'        => ['Dermatologie', 'Rougeurs cutanées — consultation dermatologique recommandée.', 2],
        'éruption'       => ['Dermatologie', 'Éruption cutanée — consultation dermatologique recommandée.', 3],
        'allergie'       => ['Dermatologie', 'Réaction allergique — consultation dermatologique ou allergologique.', 4],
        'skin'           => ['Dermatologie', 'Skin problem reported — dermatological consultation recommended.', 2],
        'jilda'          => ['Dermatologie', 'Mochkla fi jilda — lazmek tbib jildia.', 2],
        'جلدية'          => ['Dermatologie', 'مشكلة جلدية - ننصح باستشارة طبيب جلدية.', 2],

        // --- Ophtalmologie ---
        'yeux'           => ['Ophtalmologie', 'Problème oculaire — consultation ophtalmologique recommandée.', 3],
        'oeil'           => ['Ophtalmologie', 'Problème oculaire — consultation ophtalmologique recommandée.', 3],
        'vue'            => ['Ophtalmologie', 'Troubles de la vision — bilan ophtalmologique nécessaire.', 4],
        'vision'         => ['Ophtalmologie', 'Troubles de la vision — bilan ophtalmologique nécessaire.', 4],
        'eyes'           => ['Ophtalmologie', 'Eye problem — ophthalmological consultation recommended.', 3],
        '3iniya'         => ['Ophtalmologie', 'Wje3a fi 3inik — lazmek tbib 3ini.', 3],
        'عيني'           => ['Ophtalmologie', 'وجع في العين - ننصح باستشارة طبيب عيون.', 3],

        // --- ORL ---
        'oreille'        => ['ORL', 'Problème auriculaire — consultation ORL recommandée.', 3],
        'gorge'          => ['ORL', 'Mal de gorge — consultation ORL recommandée.', 3],
        'nez'            => ['ORL', 'Problème nasal — consultation ORL conseillée.', 2],
        'sinusite'       => ['ORL', 'Sinusite suspectée — consultation ORL recommandée.', 3],
        'angine'         => ['ORL', 'Angine suspectée — consultation ORL nécessaire.', 4],
        'throat'         => ['ORL', 'Throat pain — ENT consultation recommended.', 3],
        'khachmi'        => ['ORL', 'Mochkla fi khachmek — tbib ORL ychoofek.', 2],
        'gorgi'          => ['ORL', 'Wje3a fi gorjmatek — tbib ORL ychoofek.', 3],
        'خشمي'           => ['ORL', 'مشكلة في الأنف - ننصح باستشارة طبيب اختصاص أنف أذن حنجرة.', 2],

        // --- Orthopédie / Rhumatologie ---
        'dos'            => ['Orthopédie', 'Douleurs dorsales — consultation orthopédique recommandée.', 3],
        'genou'          => ['Orthopédie', 'Douleur au genou — évaluation orthopédique conseillée.', 3],
        'articulation'   => ['Rhumatologie', 'Douleurs articulaires — consultation rhumatologique recommandée.', 3],
        'os'             => ['Orthopédie', 'Douleur osseuse — consultation orthopédique recommandée.', 4],
        'fracture'       => ['Orthopédie', 'Suspicion de fracture — consultation orthopédique URGENTE.', 8],
        'cheville'       => ['Orthopédie', 'Douleur à la cheville — évaluation orthopédique conseillée.', 3],
        'épaule'         => ['Orthopédie', 'Douleur à l\'épaule — consultation orthopédique recommandée.', 3],
        'back'           => ['Orthopédie', 'Back pain — orthopaedic consultation recommended.', 3],
        'dhahri'         => ['Orthopédie', 'Wje3a fi dhahrek — tbib orthopédie lazmek.', 3],
        'dahri'          => ['Orthopédie', 'Wje3a fi dhahrek — tbib orthopédie lazmek.', 3],
        'ظهري'           => ['Orthopédie', 'وجع في الظهر - ننصح باستشارة طبيب عظام.', 3],

        // --- Pédiatrie ---
        'enfant'         => ['Pédiatrie', 'Symptôme chez un enfant — consultation pédiatrique recommandée.', 4],
        'bébé'           => ['Pédiatrie', 'Symptôme chez un nourrisson — consultation pédiatrique recommandée.', 5],
        'fils'           => ['Pédiatrie', 'Symptôme chez un enfant — consultation pédiatrique recommandée.', 4],
        'fille'          => ['Pédiatrie', 'Symptôme chez un enfant — consultation pédiatrique recommandée.', 4],
        'nourrisson'     => ['Pédiatrie', 'Symptôme chez un nourrisson — consultation pédiatrique URGENTE.', 6],
        'child'          => ['Pédiatrie', 'Symptom in a child — paediatric consultation recommended.', 4],
        'baby'           => ['Pédiatrie', 'Symptom in an infant — paediatric consultation recommended.', 5],
        'tfol'           => ['Pédiatrie', 'Weldek mridh — lazmek tbib sghar.', 4],
        'tofla'          => ['Pédiatrie', 'Bentek mridha — lazmek tbib sghar.', 4],

        // --- Psychiatrie ---
        'anxiété'        => ['Psychiatrie', 'Troubles anxieux — consultation psychiatrique ou psychologique recommandée.', 3],
        'dépression'     => ['Psychiatrie', 'Symptômes dépressifs — suivi psychiatrique recommandé.', 4],
        'insomnie'       => ['Psychiatrie', 'Troubles du sommeil — consultation recommandée.', 3],
        'stress'         => ['Psychiatrie', 'Stress important — consultation psychologique recommandée.', 3],
        'anxiety'        => ['Psychiatrie', 'Anxiety disorders — psychiatric or psychological consultation recommended.', 3],

        // --- Urologie ---
        'urine'          => ['Urologie', 'Troubles urinaires — consultation urologique recommandée.', 3],
        'rein'           => ['Urologie', 'Douleur rénale — consultation urologique nécessaire.', 5],
        'reins'          => ['Urologie', 'Douleur rénale — consultation urologique nécessaire.', 5],

        // --- Signes de gravité générale ---
        'fièvre'         => ['Médecine Générale', 'Fièvre signalée — consultation médicale recommandée.', 4],
        'fatigue'        => ['Médecine Générale', 'Fatigue persistante — bilan général recommandé.', 2],
        'sang'           => ['Médecine Générale', 'Saignement signalé — consultation médicale urgente.', 7],
        'saignement'     => ['Médecine Générale', 'Saignement signalé — consultation médicale urgente.', 7],
        'douleur'        => ['Médecine Générale', 'Douleur signalée — consultation médicale recommandée.', 3],
        'mal'            => ['Médecine Générale', 'Douleur signalée — consultation médicale recommandée.', 2],
        'fever'          => ['Médecine Générale', 'Fever reported — medical consultation recommended.', 4],
        'pain'           => ['Médecine Générale', 'Pain reported — medical consultation recommended.', 3],
        'tired'          => ['Médecine Générale', 'Fatigue reported — general check-up recommended.', 2],
        'skhana'         => ['Médecine Générale', 'Andek skhana — lazmek tchoof tbib.', 4],
        's5ana'          => ['Médecine Générale', 'Andek skhana — lazmek tchoof tbib.', 4],
        'te3eb'          => ['Médecine Générale', 'Te3eb barcha — lazmek bilan complet.', 2],
        'youja3'         => ['Médecine Générale', 'Andek wje3a — tbib généraliste lazmek.', 3],
        'وجيعة'          => ['Médecine Générale', 'عندك وجيعة - ننصح باستشارة طبيب عام.', 3],
        'سخانة'          => ['Médecine Générale', 'عندك سخانة - ننصح باستشارة طبيب عام.', 4],
    ];

    /**
     * Emergency keywords that trigger the alert workflow.
     */
    private const EMERGENCY_KEYWORDS = [
        'urgence', 'urgent', 'grave', 'mourir', 'mort', 'étouffer',
        'paralysie', 'convulsions', 'évanouissement', 'inconscient',
        'hémorragie', 'accident', 'crise cardiaque', 'avc',
        'emergency', 'die', 'death', 'choking', 'unconscious', 'heart attack',
        'sakta', 'mout', 'nmout', 'nmoutou', 'accident', 'mouch faye9', 'ghayeb',
    ];

    /**
     * Analyze symptom text and return structured results.
     *
     * @return array{
     *   matches: array<array{specialization: string, reason: string, urgency: int}>,
     *   is_emergency: bool,
     *   top_specialization: string|null,
     *   max_urgency: int,
     *   response_text: string
     * }
     */
    public function analyze(string $text): array
    {
        $normalized = mb_strtolower(trim($text));
        $matches = [];
        $seenSpecs = [];
        $isEmergency = false;

        // Check for emergency keywords
        foreach (self::EMERGENCY_KEYWORDS as $keyword) {
            if (str_contains($normalized, $keyword)) {
                $isEmergency = true;
                break;
            }
        }

        // Match symptoms
        foreach (self::SYMPTOM_MAP as $keyword => [$spec, $reason, $urgency]) {
            if (str_contains($normalized, mb_strtolower($keyword))) {
                if (!isset($seenSpecs[$spec]) || $seenSpecs[$spec]['urgency'] < $urgency) {
                    $seenSpecs[$spec] = [
                        'specialization' => $spec,
                        'reason' => $reason,
                        'urgency' => $urgency,
                    ];
                }
            }
        }

        $matches = array_values($seenSpecs);

        // Sort by urgency descending
        usort($matches, fn($a, $b) => $b['urgency'] <=> $a['urgency']);

        $topSpec = !empty($matches) ? $matches[0]['specialization'] : null;
        $maxUrgency = !empty($matches) ? $matches[0]['urgency'] : 0;

        // Force emergency if urgency >= 8
        if ($maxUrgency >= 8) {
            $isEmergency = true;
        }

        // Build response text
        $responseText = $this->buildResponseText($matches, $isEmergency);

        return [
            'matches' => $matches,
            'is_emergency' => $isEmergency,
            'top_specialization' => $topSpec,
            'max_urgency' => $maxUrgency,
            'response_text' => $responseText,
        ];
    }

    private function buildResponseText(array $matches, bool $isEmergency): string
    {
        if (empty($matches)) {
            return "Je n'ai pas pu identifier de symptôme spécifique dans votre message. "
                 . "Pouvez-vous décrire plus précisément ce que vous ressentez ? "
                 . "Par exemple : « J'ai mal à la tête », « J'ai des douleurs au ventre », etc.";
        }

        $lines = [];

        if ($isEmergency) {
            $lines[] = "⚠️ **ALERTE** — Vos symptômes semblent nécessiter une attention médicale urgente.";
            $lines[] = "";
        }

        $lines[] = "Voici mon analyse de vos symptômes :";
        $lines[] = "";

        foreach (array_slice($matches, 0, 3) as $i => $match) {
            $urgencyLabel = $this->urgencyLabel($match['urgency']);
            $lines[] = sprintf(
                "**%d.** %s → **%s** (Urgence: %s)",
                $i + 1,
                $match['reason'],
                $match['specialization'],
                $urgencyLabel
            );
        }

        $lines[] = "";

        if ($isEmergency) {
            $lines[] = "🔴 Je vous recommande fortement d'envoyer cette analyse à un médecin pour une évaluation immédiate.";
        } else {
            $lines[] = "💡 Vous pouvez envoyer cette analyse à un médecin pour vérification, ou prendre directement rendez-vous.";
        }

        return implode("\n", $lines);
    }

    private function urgencyLabel(int $score): string
    {
        if ($score >= 8) return '🔴 Critique';
        if ($score >= 5) return '🟠 Élevée';
        if ($score >= 3) return '🟡 Modérée';
        return '🟢 Faible';
    }
}
