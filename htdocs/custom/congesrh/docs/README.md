# Module Dolibarr Conges RH

Ce module implemente la gestion des conges employes avec workflow RH:

- Soumission mobile des demandes avec motif et justification obligatoire.
- Validation manager puis RH (ou bypass manager selon politique).
- Notifications push et email a chaque etape.
- Mise a jour du statut de la demande visible via API.
- Controle des jours ouvrables (hors week-end et jours feries).
- Gestion du quota annuel, des conges pris et du cumul limite.
- Gestion des cas limites: demandes simultanees, chevauchements, absence prolongee, absence de manager.
- Historique complet des transitions de statut.
- Exposition des demandes sous forme d'evenements calendrier.

## Installation

1. Copier `htdocs/custom/congesrh` dans l'instance Dolibarr.
2. Activer le module **CongesRH** depuis `Accueil > Configuration > Modules`.
3. Ouvrir `Accueil > Configuration > Modules > CongesRH > Configuration`.
4. Definir:
   - quota annuel (`CONGESRH_ANNUAL_QUOTA`)
   - cumul maximum (`CONGESRH_MAX_CARRYOVER`)
   - seuil absence prolongee (`CONGESRH_PROLONGED_THRESHOLD`)
   - utilisateur RH par defaut (`CONGESRH_DEFAULT_RH_USER`)
   - token API partage (`CONGESRH_API_SHARED_TOKEN`)

## Structure des donnees

- `llx_congesrh_request`: demandes de conge.
- `llx_congesrh_history`: transitions de statut.
- `llx_congesrh_notification`: file de notifications push/email.
- `llx_congesrh_public_holiday`: jours feries.
- `llx_congesrh_user_hierarchy`: rattachement employe -> manager/RH.
- `llx_congesrh_policy`: politiques RH specifiques.

## Workflow de validation

Statuts principaux:

1. `SUBMITTED`
2. `MANAGER_APPROVED` ou `MANAGER_REJECTED`
3. `RH_APPROVED` ou `RH_REJECTED`

Regles:

- Si manager requis et present: etape manager obligatoire.
- Si manager absent: bascule en validation RH directe.
- Si RH absent et `CONGESRH_DEFAULT_RH_USER` defini: RH par defaut.
- Toute transition ecrit une entree dans `llx_congesrh_history`.

## API mobile

Fichier: `htdocs/custom/congesrh/api/requests.php`

Authentification:

- Header `Authorization: Bearer <token>`
- token = `CONGESRH_API_SHARED_TOKEN`

Actions:

- `POST ?action=submit`
  - payload minimal:
    - `api_actor_id`
    - `fk_user` (optionnel, sinon api_actor_id)
    - `date_start`, `date_end`
    - `reason`
    - `justification_text` ou `justification_url`
  - retour: statut initial et solde.

- `POST ?action=manager_decision`
  - payload: `api_actor_id`, `request_id`, `approve` (bool), `comment`
  - droits: `can_validate_manager=true` et actor = manager rattache (ou admin).

- `POST ?action=rh_decision`
  - payload: `api_actor_id`, `request_id`, `approve` (bool), `comment`
  - droits: `can_validate_rh=true` et actor = RH rattache (ou admin).

- `GET ?action=list&fk_user=<id>&date_from=YYYY-MM-DD&date_to=YYYY-MM-DD&status=...`
- `GET ?action=history&request_id=<id>`
- `GET ?action=calendar&date_from=YYYY-MM-DD&date_to=YYYY-MM-DD[&fk_user=<id>]`
- `GET ?action=balance&fk_user=<id>&year=YYYY`

## Notifications

Chaque etape produit des notifications:

- Soumission: employe + manager (ou RH directe)
- Decision manager: employe + RH si approuvee
- Decision RH: employe

Canaux:

- PUSH: enregistrement dans `llx_congesrh_notification` (a traiter par worker mobile).
- EMAIL: enregistrement + envoi immediat via `CMailFile`.

## Politiques RH specifiques (optionnelles)

Codes supportes:

- `MAX_CONSECUTIVE_DAYS`
- `REQUIRE_ATTACHMENT_AFTER_DAYS`
- `MIN_NOTICE_DAYS`
- `MAX_PENDING_REQUESTS`

Chaque politique est stockee en JSON:

```json
{"value": 5}
```

## Cas limites couverts

- Demandes simultanees: lock transactionnel + advisory lock.
- Conges chevauchants: refus si overlap avec demande active.
- Jours feries: exclus du calcul des jours.
- Absences prolongees: flag `is_prolonged`.
- Employe sans manager: bascule vers RH directe.
- Politiques RH specifiques: moteur de regles configurable.
- Integration calendrier: endpoint `action=calendar`.
- Historique demandes: endpoint `action=history`.
- Notifications email: activees via constante globale.
