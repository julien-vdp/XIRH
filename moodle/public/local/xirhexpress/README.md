# XIRH · Évaluations par QR code

Deux modes sur une même banque de questions Moodle : le quiz natif du parcours, et des sessions indépendantes pour les participants sans compte. Aucun compte étudiant, mot de passe, adresse fictive ou inscription au cours n’est créé par ce plugin.

## Utilisation

1. Préparer un quiz Moodle avec ses questions et son barème. Les QCM, vrai/faux, réponses courtes ou numériques, appariements, BPMN XIRH et réponses libres en texte brut sans pièce jointe sont disponibles. Les questions aléatoires et les autres types sont explicitement refusés.
2. Ouvrir **Évaluations par QR code** dans le quiz. Donner un titre, une date de fin, les groupes proposés (ou une saisie libre) et une capacité d’accueil, puis confirmer l’ouverture aux détenteurs du lien.
3. Cliquer sur **Projeter le QR code**. Les apprenants scannent et saisissent prénom, nom, groupe. Le QR et ses liens sont générés sur ce Moodle, sans service tiers.
4. Les QCM sont corrigés par le moteur de questions Moodle. Les dessins et réponses libres se corrigent dans **QR code et résultats → Voir / corriger**. Les points des questions sont ramenés à la note maximale du quiz ; les retraits de surveillance sont ensuite soustraits une seule fois, avec un minimum de zéro.
5. Filtrer par groupe et exporter en CSV. Un retrait peut être annulé avec un motif. La suppression d’une copie demande une confirmation et supprime aussi son usage de questions et ses incidents.

## Comportement des accès

- Chaque session fige les versions exactes des questions, leurs points et les règles de surveillance à son ouverture. Les références natives empêchent la suppression de questions utilisées. Modifier ensuite le quiz ne change pas cette session.
- Le QR est une invitation publique de 256 bits, limitée dans le temps. Il ne révèle pas les copies. Le nom et le groupe restent une **identité déclarée**, sans vérification d’identité.
- Chaque copie appartient à un secret aléatoire conservé dans la session Moodle du navigateur, distinct du lien d’invitation. Les requêtes d’écriture exigent également le jeton anti-CSRF. Changer un identifiant dans une URL ne permet pas de consulter ou modifier une autre copie.
- Les participants ne reçoivent aucun droit d’accès au cours. Les tableaux et corrections exigent les capacités formateur dans le contexte du quiz concerné. Les copies invités n’entrent pas dans le carnet de notes du parcours : elles ont un suivi dédié, lié au quiz source.
- Fermer les inscriptions bloque les nouveaux participants. Ceux déjà entrés peuvent finir jusqu’à la date de fin. À l’échéance, le cron Moodle remet les dernières réponses enregistrées ; une connexion tardive ne permet pas de remplacer ces réponses. Le navigateur sauvegarde après les modifications et réessaie si le réseau revient. Une fermeture brutale ou une coupure durable peut perdre des changements non encore confirmés.
- La surveillance réutilise le moniteur CD ExamFocus XIRH, avec un collecteur indépendant authentifié par la session du participant. Les incidents et notes du quiz natif restent séparés. Le navigateur ne prouve pas une fraude et ne détecte pas un téléphone ; le formateur peut annuler un retrait documenté.
- Une copie remise est en lecture seule. Le participant conserve son navigateur et ses cookies pour revenir à son reçu ou à sa note. Une nouvelle session de navigateur ne récupère pas une copie à partir du seul nom.

## Installation et vérification

Moodle 5.2+, `quizaccess_cdexamsave` XIRH 1.3.0 et `qtype_xirhbpmn` 1.0.1. Installer le répertoire `local/xirhexpress` et mettre à niveau Moodle par son mécanisme natif. Aucun changement du cœur, des inscriptions ou des droits d’accès aux cours. Les capacités du nouveau plugin sont attribuées aux rôles formateur existants par l’installation native. Activer le cron Moodle pour les remises automatiques.

Tests natifs : `vendor/bin/phpunit --testsuite local_xirhexpress_testsuite`. Le moniteur dispose de scénarios de régression dans `mod/quiz/accessrule/cdexamsave/tools/monitor_test.cjs`, sur la source et le fichier compilé. Recompiler le JavaScript avec `node local/xirhexpress/tools/build.cjs` et le moniteur avec son outil de construction.

Les métadonnées de confidentialité sont déclarées auprès de Moodle. Les participants sans compte demandent l’accès ou la suppression au formateur à l’aide de leur référence de copie. Aucun transfert vers un service QR ou d’analyse tiers. Les données sont conservées jusqu’à suppression ; supprimer le quiz source supprime ses sessions express et leurs copies. Les sessions express ne sont pas incluses dans une sauvegarde/restauration native d’un cours : elles nécessitent la sauvegarde complète de la base Moodle et des fichiers du site.

Licence GNU GPL v3 ou ultérieure.
