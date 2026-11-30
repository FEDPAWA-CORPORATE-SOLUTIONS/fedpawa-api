<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        // Table des informations bancaires du compte destinataire FEDPAWA
        Schema::create('infos_bancaires', function (Blueprint $table) {
            $table->integer('id')->autoIncrement()->nullable();
            $table->text('nom_titulaire');
            $table->text('numero_compte')->nullable();
            $table->text('iban')->nullable();
            $table->text('bic_swift')->nullable();
            $table->text('nom_banque');
            $table->text('devise')->default('XAF');
            $table->boolean('est_active')->default(true);
            $table->timestamps();
        });

        // Table des preuves de virement bancaire soumises par les clients
        Schema::create('paiements_virements', function (Blueprint $table) {
            $table->integer('id')->autoIncrement()->nullable();
            $table->integer('client_id');
            $table->integer('draft_id')->nullable();
            $table->text('montant');
            $table->text('devise');
            $table->text('titulaire_compte'); // Account Holder Full Name
            $table->text('banque_origine'); // Originating Bank Name
            $table->text('derniers_chiffres_compte'); // Last 4 Digits of Sending Account (or IBAN)
            $table->text('reference_transaction'); // Transaction Reference / Trace ID
            $table->text('preuve_path'); // Chemin du fichier uploadé (screenshot, reçu PDF)
            $table->text('statut')->default('en_attente'); // en_attente, valide, rejete
            $table->timestamp('date_soumission')->useCurrent();
            $table->timestamp('date_validation')->nullable();
            $table->text('motif_rejet')->nullable();
            $table->integer('valide_par')->nullable(); // ID admin qui a validé
            $table->foreign('client_id')->references('id')->on('clients');
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('paiements_virements');
        Schema::dropIfExists('infos_bancaires');
    }
};
