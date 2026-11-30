<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;

class PaiementVirementController extends Controller
{
    /** POST /api/v1/souscription/{draftId}/paiement-virement/init
     * Initialise un paiement par virement bancaire.
     * Retourne les infos bancaires du compte destinataire.
     */
    public function init(Request $request, int $draftId): JsonResponse
    {
        $user = $request->user();

        $infos = DB::table('infos_bancaires')
            ->where('est_active', true)
            ->orderByDesc('id')
            ->first();

        if (!$infos) {
            return response()->json([
                'error' => 'Aucune information bancaire configurée.',
            ], 500);
        }

        // Récupérer le montant depuis le draft ou le payload
        $input = $request->all();
        $montant = $input['montant'] ?? null;
        $devise = $input['devise'] ?? 'XAF';

        // Créer l'enregistrement de paiement virement en attente
        $paiementId = DB::table('paiements_virements')->insertGetId([
            'client_id' => $user->id,
            'draft_id' => $draftId,
            'montant' => $montant,
            'devise' => $devise,
            'titulaire_compte' => '',
            'banque_origine' => '',
            'derniers_chiffres_compte' => '',
            'reference_transaction' => '',
            'preuve_path' => '',
            'statut' => 'en_attente',
            'date_soumission' => now(),
        ]);

        return response()->json([
            'status' => 'virement_initialise',
            'paiement_id' => $paiementId,
            'infos_bancaires' => [
                'nom_titulaire' => $infos->nom_titulaire,
                'numero_compte' => $infos->numero_compte,
                'iban' => $infos->iban,
                'bic_swift' => $infos->bic_swift,
                'nom_banque' => $infos->nom_banque,
                'devise' => $infos->devise,
            ],
            'montant' => $montant,
            'message' => 'Veuillez effectuer le virement bancaire puis uploader votre preuve de paiement.',
        ]);
    }

    /** POST /api/v1/souscription/{draftId}/paiement-virement/preuve
     * Upload de la preuve de virement + infos d'authentification.
     */
    public function uploadPreuve(Request $request, int $draftId): JsonResponse
    {
        $user = $request->user();

        $request->validate([
            'preuve' => ['required', 'file', 'max:10240'], // 10 Mo max
            'titulaire_compte' => ['required', 'string', 'max:255'],
            'banque_origine' => ['required', 'string', 'max:255'],
            'derniers_chiffres_compte' => ['required', 'string', 'max:50'],
            'reference_transaction' => ['required', 'string', 'max:255'],
        ]);

        // Récupérer le paiement virement en attente pour ce client/draft
        $paiement = DB::table('paiements_virements')
            ->where('client_id', $user->id)
            ->where('draft_id', $draftId)
            ->where('statut', 'en_attente')
            ->orderByDesc('id')
            ->first();

        if (!$paiement) {
            return response()->json([
                'error' => 'Aucun paiement virement en attente trouvé.',
            ], 404);
        }

        // Uploader le fichier preuve
        $fichier = $request->file('preuve');
        $nomOriginal = $fichier->getClientOriginalName();
        $nomStockage = 'pv_' . uniqid() . '_' . preg_replace('/[^a-zA-Z0-9._-]/', '_', $nomOriginal);
        $chemin = $fichier->storeAs('paiements-virements', $nomStockage, 'public');
        $url = Storage::url($chemin);

        // Mettre à jour l'enregistrement
        DB::table('paiements_virements')
            ->where('id', $paiement->id)
            ->update([
                'titulaire_compte' => $request->string('titulaire_compte'),
                'banque_origine' => $request->string('banque_origine'),
                'derniers_chiffres_compte' => $request->string('derniers_chiffres_compte'),
                'reference_transaction' => $request->string('reference_transaction'),
                'preuve_path' => $chemin,
                'date_soumission' => now(),
            ]);

        try {
            AuditLogger::log('PAIEMENT_VIREMENT_PREUVE', $user->id, 'client', 'Preuve virement uploadée pour draft #' . $draftId);
        } catch (\Throwable $e) {
            // L'audit est non bloquant
        }

        return response()->json([
            'status' => 'preuve_upload',
            'paiement_id' => $paiement->id,
            'preuve_path' => $url,
            'message' => 'Votre preuve de virement a été envoyée. Elle sera vérifiée par notre équipe.',
        ], 201);
    }

    /** GET /api/v1/admin/paiements-virements/en-attente
     * Liste les virements en attente pour validation admin.
     */
    public function listeEnAttente(Request $request): JsonResponse
    {
        $user = $request->user();

        // Vérifier que c'est un admin
        $isAdmin = DB::table('admins')->where('email', $user->email)->exists()
            || DB::table('clients')->where('email', $user->email)->where('role', 'admin')->exists();

        if (!$isAdmin) {
            return response()->json(['error' => 'Accès administrateur requis.'], 403);
        }

        $virements = DB::table('paiements_virements as pv')
            ->join('clients as c', 'c.id', '=', 'pv.client_id')
            ->select(
                'pv.id',
                'pv.client_id',
                'c.nom as client_nom',
                'c.email as client_email',
                'c.entreprise',
                'pv.montant',
                'pv.devise',
                'pv.titulaire_compte',
                'pv.banque_origine',
                'pv.derniers_chiffres_compte',
                'pv.reference_transaction',
                'pv.preuve_path',
                'pv.statut',
                'pv.date_soumission',
                'pv.date_validation',
                'pv.motif_rejet',
                'pv.draft_id',
            )
            ->orderByDesc('pv.date_soumission')
            ->get();

        return response()->json([
            'virements' => $virements,
        ]);
    }

    /** GET /api/v1/admin/paiements-virements/{id}/detail
     * Détail complet d'un virement avec sa preuve.
     */
    public function detail(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $isAdmin = DB::table('admins')->where('email', $user->email)->exists()
            || DB::table('clients')->where('email', $user->email)->where('role', 'admin')->exists();

        if (!$isAdmin) {
            return response()->json(['error' => 'Accès administrateur requis.'], 403);
        }

        $virement = DB::table('paiements_virements as pv')
            ->join('clients as c', 'c.id', '=', 'pv.client_id')
            ->select(
                'pv.id',
                'pv.client_id',
                'c.nom as client_nom',
                'c.email as client_email',
                'c.entreprise',
                'pv.montant',
                'pv.devise',
                'pv.titulaire_compte',
                'pv.banque_origine',
                'pv.derniers_chiffres_compte',
                'pv.reference_transaction',
                'pv.preuve_path',
                'pv.statut',
                'pv.date_soumission',
                'pv.date_validation',
                'pv.motif_rejet',
                'pv.valide_par',
            )
            ->where('pv.id', $id)
            ->first();

        if (!$virement) {
            return response()->json(['error' => 'Paiement introuvable.'], 404);
        }

        // Récupérer l'URL complète de la preuve
        $preuveUrl = null;
        if ($virement->preuve_path) {
            $preuveUrl = Storage::url($virement->preuve_path);
        }

        return response()->json([
            'virement' => [
                'id' => $virement->id,
                'client_id' => $virement->client_id,
                'client_nom' => $virement->client_nom,
                'client_email' => $virement->client_email,
                'client_entreprise' => $virement->entreprise,
                'montant' => $virement->montant,
                'devise' => $virement->devise,
                'titulaire_compte' => $virement->titulaire_compte,
                'banque_origine' => $virement->banque_origine,
                'derniers_chiffres_compte' => $virement->derniers_chiffres_compte,
                'reference_transaction' => $virement->reference_transaction,
                'preuve_path' => $virement->preuve_path,
                'preuve_url' => $preuveUrl,
                'statut' => $virement->statut,
                'date_soumission' => $virement->date_soumission,
                'date_validation' => $virement->date_validation,
                'motif_rejet' => $virement->motif_rejet,
                'valide_par' => $virement->valide_par,
                'draft_id' => $virement->draft_id,
            ],
        ]);
    }

    /** POST /api/v1/admin/paiements-virements/{id}/valider
     * Valide un virement bancaire (admin).
     */
    public function valider(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $isAdmin = DB::table('admins')->where('email', $user->email)->exists()
            || DB::table('clients')->where('email', $user->email)->where('role', 'admin')->exists();

        if (!$isAdmin) {
            return response()->json(['error' => 'Accès administrateur requis.'], 403);
        }

        $paiement = DB::table('paiements_virements')->where('id', $id)->first();
        if (!$paiement) {
            return response()->json(['error' => 'Paiement introuvable.'], 404);
        }

        if ($paiement->statut !== 'en_attente') {
            return response()->json(['error' => 'Ce paiement a déjà été traité.'], 400);
        }

        DB::table('paiements_virements')
            ->where('id', $id)
            ->update([
                'statut' => 'valide',
                'date_validation' => now(),
                'valide_par' => $user->id,
            ]);

        try {
            AuditLogger::log('PAIEMENT_VIREMENT_VALIDE', $user->id, 'admin', 'Virement #' . $id . ' validé');
        } catch (\Throwable $e) {
            // L'audit est non bloquant
        }

        return response()->json([
            'status' => 'valide',
            'message' => 'Virement validé avec succès.',
        ]);
    }

    /** POST /api/v1/admin/paiements-virements/{id}/rejeter
     * Rejette un virement bancaire (admin).
     */
    public function rejeter(Request $request, int $id): JsonResponse
    {
        $user = $request->user();

        $isAdmin = DB::table('admins')->where('email', $user->email)->exists()
            || DB::table('clients')->where('email', $user->email)->where('role', 'admin')->exists();

        if (!$isAdmin) {
            return response()->json(['error' => 'Accès administrateur requis.'], 403);
        }

        $request->validate([
            'motif_rejet' => ['required', 'string', 'max:500'],
        ]);

        $paiement = DB::table('paiements_virements')->where('id', $id)->first();
        if (!$paiement) {
            return response()->json(['error' => 'Paiement introuvable.'], 404);
        }

        if ($paiement->statut !== 'en_attente') {
            return response()->json(['error' => 'Ce paiement a déjà été traité.'], 400);
        }

        DB::table('paiements_virements')
            ->where('id', $id)
            ->update([
                'statut' => 'rejete',
                'date_validation' => now(),
                'valide_par' => $user->id,
                'motif_rejet' => $request->string('motif_rejet'),
            ]);

        try {
            AuditLogger::log('PAIEMENT_VIREMENT_REJETE', $user->id, 'admin', 'Virement #' . $id . ' rejeté');
        } catch (\Throwable $e) {
            // L'audit est non bloquant
        }

        return response()->json([
            'status' => 'rejete',
            'message' => 'Virement rejeté.',
        ]);
    }

    /** GET /api/v1/souscription/{draftId}/paiement-virement/status
     * Récupère le statut d'un virement bancaire pour un draft donné (client).
     */
    public function status(Request $request, int $draftId): JsonResponse
    {
        $user = $request->user();

        $paiement = DB::table('paiements_virements')
            ->where('draft_id', $draftId)
            ->where('client_id', $user->id)
            ->orderByDesc('id')
            ->first();

        if (!$paiement) {
            return response()->json([
                'status' => 'aucun',
                'message' => 'Aucun virement trouvé pour ce draft.',
            ], 404);
        }

        return response()->json([
            'status' => $paiement->statut,
            'statut' => $paiement->statut,
            'motif_rejet' => $paiement->motif_rejet ?? null,
            'date_validation' => $paiement->date_validation ?? null,
            'montant' => $paiement->montant ?? null,
            'devise' => $paiement->devise ?? null,
            'reference_transaction' => $paiement->reference_transaction ?? null,
            'preuve_path' => $paiement->preuve_path ?? null,
        ]);
    }
}
