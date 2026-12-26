<?php

return [
    'package_price' => ':credits crédits · :price',
    'topics' => [
        'getting-started' => ['title' => 'Premiers pas', 'summary' => 'Créez votre compte et votre première chanson.'],
        'creating-songs' => ['title' => 'Créer des chansons', 'summary' => 'Paroles, écriture assistée, styles musicaux, voix et durées.'],
        'languages-and-pronunciation' => ['title' => 'Langues et prononciation', 'summary' => 'Langues prises en charge et conseils pour un chant plus clair.'],
        'credits-and-payments' => ['title' => 'Crédits et paiements', 'summary' => 'Tarifs, achats de crédits et remboursements.'],
        'files-covers-and-reels' => ['title' => 'Fichiers, pochettes et reels', 'summary' => 'Téléchargements, pochettes, reels et durée de conservation des fichiers.'],
        'account-and-privacy' => ['title' => 'Compte et confidentialité', 'summary' => 'Connexion, chansons privées, partage et suppression de compte.'],
        'fixing-problems' => ['title' => 'Résoudre un problème', 'summary' => 'Comprenez les messages d’erreur et découvrez quoi faire.'],
    ],
    'articles' => [
        'what-is-shrang' => ['title' => 'Qu’est-ce que Shrang ?', 'body' => <<<'TEXT'
Shrang transforme vos mots en chansons. Choisissez la langue du chant, puis ajoutez votre poème ou laissez Shrang écrire à partir de votre idée. Vous pouvez aussi créer une musique sans chant.
TEXT],
        'create-your-first-song' => ['title' => 'Créer votre première chanson', 'body' => <<<'TEXT'
1. Ouvrez **Créer une chanson**. La langue du chant doit correspondre à celle du poème.
2. Choisissez **Écrire les paroles pour moi**, **J’ai des paroles** ou **Musique de fond**. La musique de fond est sans chant.
3. Décrivez brièvement votre idée ou collez le poème. Si une suggestion apparaît après **Continuer**, changez d’option sans perdre votre texte ou choisissez **Non, continuer ainsi**.
4. Choisissez le style et la voix, puis la durée.
5. Choisissez **Publique** ou **Privée**. Une chanson publique peut apparaître dans les recherches. Vous seul pouvez écouter une chanson privée.
6. Vérifiez vos choix et sélectionnez **Créer une chanson**.
TEXT],
        'free-credits' => ['title' => 'Les crédits gratuits à l’inscription', 'body' => <<<'TEXT'
Votre première chanson complète est gratuite. Les nouveaux comptes qui remplissent les conditions peuvent recevoir {{signup_bonus}} crédits gratuits. Si Shrang vous demande de confirmer votre adresse e-mail, faites-le d’abord. Chaque personne peut recevoir les crédits gratuits une seule fois. Une boîte e-mail qui en a déjà reçu ou un réseau qui a atteint sa limite de crédits gratuits peut ne plus y avoir droit. Ne créez pas d’autres comptes pour obtenir plus de crédits gratuits. Ces crédits n’ont aucune valeur monétaire.
TEXT],
        'writing-lyrics' => ['title' => 'Écrire des paroles faciles à chanter', 'body' => <<<'TEXT'
- Écrivez des paroles courtes. Les chansons courtes sont plus claires. Consultez le nombre de mots conseillé sous le champ des paroles.
- Placez chaque vers sur une ligne et laissez une ligne vide entre les couplets. Ces pauses donnent à la voix le temps de respirer.
- Utilisez l’orthographe habituelle. Les signes d’allongement et les caractères décoratifs sont retirés automatiquement.
- Utilisez des mots que vous avez écrits ou que vous êtes autorisé à utiliser.
TEXT],
        'write-for-me' => ['title' => 'Laisser Shrang écrire les paroles', 'body' => <<<'TEXT'
Choisissez la langue, puis **Écrire les paroles pour moi**. Dites à qui s’adresse la chanson et ce que vous souhaitez exprimer. Sélectionnez **Continuer**. Vous pouvez modifier les paroles avant de créer la chanson.
TEXT],
        'paste-your-poem' => ['title' => 'Saisissez ou collez votre poème ou vos paroles', 'body' => 'Choisissez **J’ai des paroles**. Saisissez ou collez uniquement les mots à chanter, un vers par ligne. Utilisez l’écriture de la langue du poème. Pour le pachto, par exemple, utilisez l’alphabet pachto plutôt que latin. Vérifiez l’orthographe et retirez les notes et consignes.'],
        'birthday-song' => ['title' => 'Créer une chanson d’anniversaire', 'body' => 'Choisissez **Écrire les paroles pour moi**. Précisez l’occasion, le prénom et votre lien avec la personne, par exemple « une chanson d’anniversaire pour ma sœur Sara ». Pour un mariage ou une autre fête, changez l’occasion. Gardez la suggestion si elle convient. Vérifiez les paroles et le prénom.'],
        'style-and-voice' => ['title' => 'Choisir un style musical et une voix', 'body' => <<<'TEXT'
Chaque langue a ses styles musicaux, comme le ghazal ou l’attan en pachto, et la pop ou la ballade en anglais. **Laisser Shrang choisir** sélectionne le style qui convient le mieux à vos paroles. Vous pouvez aussi décrire le son, par exemple « rubab doux, lent et émouvant ».

Voix disponibles : laisser Shrang choisir, voix masculine, voix féminine, duo ou chœur.
TEXT],
        'song-lengths' => ['title' => 'Durée des chansons : 30 secondes, 60 secondes ou 3 minutes', 'body' => <<<'TEXT'
- 30 secondes : court et clair, idéal pour les réseaux sociaux. Prévoyez environ {{words_30}} mots.
- 60 secondes : une chanson courte et complète. Prévoyez environ {{words_60}} mots.
- 3 minutes : une chanson complète avec couplets et refrain. Prévoyez environ {{words_180}} mots.

Si vos paroles sont longues pour la durée choisie, Shrang affiche un avertissement. Vous pouvez quand même créer la chanson, mais certains mots risquent d’être chantés trop vite ou omis.
TEXT],
        'background-music' => ['title' => 'Musique de fond', 'body' => <<<'TEXT'
Choisissez **Musique de fond** dans le menu ou sur la page de création. Sélectionnez l’usage et l’ambiance, décrivez le son et créez le morceau. Il est sans chant et coûte {{bed_music}} crédits.
TEXT],
        'song-languages' => ['title' => 'Dans quelles langues puis-je créer une chanson ?', 'body' => <<<'TEXT'
Choisissez la langue de votre poème. Si vous partez d’une idée, choisissez la langue dans laquelle Shrang doit écrire et chanter. Vous pouvez la modifier au-dessus du champ sans perdre votre texte.
TEXT],
        'pronunciation-tips' => ['title' => 'Pourquoi certains mots sont-ils mal prononcés ?', 'body' => <<<'TEXT'
Nous faisons tout notre possible pour améliorer la prononciation. L’IA peut encore mal prononcer certains mots en chantant ou en lisant à voix haute.

- Vérifiez l’orthographe.
- Écrivez chaque vers sur une ligne distincte.
- Vérifiez qu’aucun mot n’est collé au suivant.
- Pour réessayer, choisissez « Créer une autre chanson » dans le Studio.
TEXT],
        'credit-costs' => ['title' => 'Combien de crédits coûte chaque option ?', 'body' => <<<'TEXT'
- Chanson de 30 secondes : {{song_30}} crédits
- Chanson de 60 secondes : {{song_60}} crédits
- Chanson de 3 minutes : {{song_180}} crédits
- Chaque chanson comprend une pochette.
- Musique de fond : {{bed_music}} crédits
- Nouvelle pochette pour une chanson : {{new_cover}} crédits
- Reel : {{reel_price}}, jusqu’à {{reels_per_day}} reels par jour
- **Écrivez les paroles pour moi** : gratuit

Shrang affiche le prix avant votre confirmation.
TEXT],
        'buying-credits' => ['title' => 'Acheter des crédits', 'body' => <<<'TEXT'
Ouvrez **Crédits** dans le menu et choisissez un pack :

{{packages}}

Stripe traite le paiement de façon sécurisée. Nous ne voyons jamais les données de votre carte. Les crédits sont ajoutés juste après le paiement et n’expirent pas tant que votre compte est actif. Sans abonnement. Si vous avez acheté des crédits, nous conservons vos chansons jusqu’à ce que vous les supprimiez.
TEXT],
        'song-failed-credits' => ['title' => 'Ma chanson a échoué. Ai-je perdu mes crédits ?', 'body' => <<<'TEXT'
Non. Si une chanson, une pochette ou un reel échoue, les crédits sont automatiquement rendus à votre compte. Vous n’avez pas besoin de nous contacter.

1. Ouvrez la chanson et lisez le message en dessous.
2. Choisissez **Réessayer**. La plupart des problèmes sont temporaires.
3. Si la création échoue de nouveau, suivez le lien **Comment résoudre le problème** dans le message.
TEXT],
        'finished-song-refunds' => ['title' => 'Pourquoi les crédits d’une chanson terminée ne sont pas remboursés', 'body' => <<<'TEXT'
Chaque chanson est créée par l’IA et chaque résultat est différent. Une fois la chanson terminée, la création a abouti et les crédits sont utilisés, même si la prononciation, la musique ou la voix ne vous conviennent pas. Essayez une durée plus courte, un autre style musical, une autre voix ou recréez la chanson.

En cas de facturation par erreur, écrivez à support@shrang.com dans un délai de 14 jours.
TEXT],
        'downloading-your-song' => ['title' => 'Télécharger votre chanson', 'body' => ''],
        'file-retention' => ['title' => 'Combien de temps mes fichiers sont-ils conservés ?', 'body' => 'Les chansons publiques restent sur Shrang jusqu’à ce que vous les supprimiez ou les rendiez privées. Chansons privées — Si vous avez acheté des crédits, nous conservons vos chansons jusqu’à ce que vous les supprimiez. Pour les comptes gratuits, nous supprimons les fichiers de la chanson, la pochette et le reel 90 jours après la création de la chanson ou son passage en mode privé, selon la date la plus récente. Le titre et les paroles restent dans votre compte.'],
        'cover-art' => ['title' => 'La pochette de votre chanson', 'body' => <<<'TEXT'
Chaque chanson comprend une pochette. Si la création de la pochette incluse échoue, la chanson reste disponible. Ouvrez-la dans **Studio** et choisissez **Nouvelle pochette** pour réessayer gratuitement. Si la chanson a déjà une pochette et que vous en voulez une autre, **Nouvelle pochette** coûte {{new_cover}} crédits. Choisissez **Utiliser la nouvelle pochette** ou **Garder l’ancienne pochette**.
TEXT],
        'making-a-reel' => ['title' => 'Créer un reel', 'body' => ''],
        'signing-in' => ['title' => 'Connexion et mots de passe', 'body' => <<<'TEXT'
Connectez-vous avec votre adresse e-mail et votre mot de passe ou avec Google. Vous avez oublié votre mot de passe ? Choisissez **Mot de passe oublié ?** sur la page de connexion et suivez les instructions dans l’e-mail. Si vous ne voyez pas notre e-mail, consultez le dossier des courriers indésirables.
TEXT],
        'song-privacy' => ['title' => 'Qui peut voir mes chansons ?', 'body' => ''],
        'deleting-your-account' => ['title' => 'Supprimer votre compte', 'body' => <<<'TEXT'
Si vous avez acheté des crédits, nous conservons vos chansons jusqu’à ce que vous les supprimiez. La suppression du compte efface les fichiers même avant la fin des 90 jours.

Ouvrez **Compte** et choisissez **Supprimer mon compte**. Suivez les étapes de vérification de votre compte, puis confirmez. Votre compte et vos fichiers seront supprimés. Téléchargez d’abord ce que vous voulez garder. Vous ne pourrez pas revenir en arrière.

Nous pouvons garder des données de base, comme les paiements, lorsque la loi l’exige. Nous gardons aussi des données codées pour éviter les demandes répétées de crédits gratuits. Consultez la [Politique de confidentialité](/privacy) pour en savoir plus.
TEXT],
        'your-data-and-privacy' => ['title' => 'Vos données et votre vie privée', 'body' => <<<'TEXT'
Nous ne vendons pas vos données. Pour obtenir une copie de vos données, les corriger ou les supprimer, écrivez à support@shrang.com. Consultez la [Politique de confidentialité](/privacy) pour en savoir plus. Vous choisissez qui peut écouter.
TEXT],
        'song-taking-a-long-time' => ['title' => 'La création de la chanson prend du temps', 'body' => <<<'TEXT'
Une chanson prend habituellement 1 à 2 minutes, une pochette 20 à 40 secondes et un reel 30 à 60 secondes. Quand le service de musique est occupé, la création peut prendre plus de temps. Vous pouvez quitter la page. Shrang continue et la chanson apparaîtra dans **Mes clips**. Les crédits sont utilisés uniquement quand la chanson est prête.
TEXT],
        'lyrics-not-accepted' => ['title' => 'Vos paroles n’ont pas été acceptées', 'body' => <<<'TEXT'
L’IA musicale refuse parfois des paroles qui ressemblent à une chanson existante ou qui contiennent des mots non autorisés. Vos crédits vous sont rendus. Essayez de modifier quelques lignes, de retirer les noms d’artistes réels ou de chansons et de relancer la création.

Les chansons de 30 secondes conviennent mieux aux paroles courtes. Pour des paroles plus longues, choisissez 60 secondes.
TEXT],
        'error-message' => ['title' => 'Je vois un message d’erreur', 'body' => ''],
    ],
];
