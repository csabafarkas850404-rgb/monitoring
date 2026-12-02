<?php

/**
 * A GYIK induló tartalma franciául - a kulcsoknak pontosan meg kell egyezniük
 * a magyar mesterpéldányéval (database/seeders/faq/hu.php), lásd ott.
 */
return [
    'general' => [
        'title' => 'Informations générales',
        'items' => [
            'what-is-it' => [
                'question' => 'À quoi sert ce site ?',
                'answer' => 'Il s’agit d’une application web que vous pouvez utiliser après avoir créé un compte. Configurez votre profil, utilisez les fonctionnalités de votre formule et gérez votre compte, votre abonnement et vos informations de facturation depuis le menu du compte.',
            ],
            'is-it-free' => [
                'question' => 'L’utilisation est-elle gratuite ?',
                'answer' => 'Oui, l’inscription et les fonctionnalités de base sont gratuites (formule Free). Si vous avez besoin de plus, vous pouvez choisir une formule payante (Standard, Premium ou Platinum) avec des limites plus élevées et des fonctionnalités supplémentaires. Vous pouvez voir les prix dans votre devise sur la page des formules.',
            ],
            'minimum-age' => [
                'question' => 'Quel âge faut-il avoir pour utiliser le site ?',
                'answer' => 'Seules les personnes majeures peuvent s’inscrire. L’âge minimum est de :min_age ans par défaut, mais il est plus élevé dans certains pays ou États (par exemple 19 ou 21 ans) : nous le vérifions lors de l’inscription selon les règles du pays choisi. Si vous croisez un utilisateur qui semble mineur, signalez-le avec le motif « Utilisateur mineur » : un tel signalement restreint immédiatement le compte jusqu’à ce que nous l’ayons examiné.',
            ],
            'devices' => [
                'question' => 'Sur quels appareils et navigateurs le site fonctionne-t-il ?',
                'answer' => 'Le site fonctionne dans un navigateur web sur ordinateur, tablette et téléphone. Nous recommandons une version à jour d’un navigateur moderne (Chrome, Firefox, Safari, Edge) avec JavaScript et les cookies activés. Les notifications push nécessitent aussi l’autorisation de votre navigateur : il la demande lors de la première activation.',
            ],
            'language' => [
                'question' => 'Comment changer de langue ?',
                'answer' => 'Lors de votre première visite, nous utilisons la langue de votre navigateur si elle fait partie des langues prises en charge (hongrois, anglais, allemand, français, espagnol) ; sinon, le site s’affiche en hongrois. Vous pouvez changer à tout moment avec le sélecteur de langue en bas de la page (même sans être connecté) ou, une fois connecté, dans la section <strong>« Apparence et langue »</strong> de la page <strong>« Mon compte »</strong> : la page change dès que vous choisissez une langue. Nous mémorisons votre choix et vous envoyons aussi les e-mails liés à votre compte dans cette langue.',
            ],
            'dark-mode' => [
                'question' => 'Existe-t-il un mode sombre ?',
                'answer' => 'Oui. Sur la page <strong>« Mon compte »</strong>, dans la section <strong>« Apparence et langue »</strong>, utilisez le bouton <strong>« Basculer entre le mode sombre et clair »</strong>. Le réglage est enregistré dans le navigateur concerné : vous devez donc le choisir séparément sur chaque appareil. Le mode clair est utilisé par défaut.',
            ],
            'cookies' => [
                'question' => 'Comment modifier mes paramètres de cookies ?',
                'answer' => 'Vous pouvez ouvrir les paramètres à tout moment avec le bouton <strong>« Paramètres des cookies »</strong> en bas de la page. Les cookies nécessaires sont indispensables au fonctionnement du site et ne peuvent pas être désactivés ; vous pouvez autoriser ou refuser séparément les cookies analytiques et marketing, ou tous les accepter ou refuser en un clic.',
            ],
            'session-expired' => [
                'question' => 'Que signifie le message « Votre session a expiré » ?',
                'answer' => 'Pour des raisons de sécurité, chaque formulaire est associé à un jeton à durée limitée. Si une page est restée ouverte très longtemps (par exemple si l’ordinateur s’est mis en veille), ce jeton peut expirer. La page se recharge alors : il suffit d’envoyer à nouveau le formulaire. En utilisation normale, le site le maintient à jour automatiquement en arrière-plan.',
            ],
            'logged-out' => [
                'question' => 'Pourquoi ai-je été déconnecté ?',
                'answer' => 'Si vous n’avez pas coché <strong>« Se souvenir de moi »</strong>, votre session expire après :session_minutes minutes d’inactivité et vous devez vous reconnecter. La suppression des cookies du navigateur ou la fermeture d’une fenêtre de navigation privée vous déconnecte également. Les connexions via Google ou Facebook sont mémorisées automatiquement.',
            ],
            'where-to-get-help' => [
                'question' => 'Où obtenir de l’aide si je ne trouve pas la réponse ici ?',
                'answer' => 'Cliquez sur le lien <strong>« Signaler un problème »</strong> en bas de la page et choisissez la partie du site concernée. Nous vous montrons d’abord les questions fréquentes correspondantes, puis (une fois connecté, si disponible) l’assistant IA, et enfin un formulaire pour nous écrire. Vous pouvez suivre vos signalements et nos réponses sur la page <strong>« Mes remarques/réclamations »</strong>, accessible en cliquant sur votre nom.',
            ],
        ],
    ],

    'registration' => [
        'title' => 'Inscription',
        'items' => [
            'how-to-register' => [
                'question' => 'Comment m’inscrire ?',
                'answer' => 'Cliquez sur le menu <strong>« Inscription »</strong>. Vous pouvez choisir :<ul><li>un compte Google ou Facebook (<strong>« Connexion Google »</strong>, <strong>« Connexion Facebook »</strong>),</li><li>votre numéro de téléphone, si vous voyez le bouton <strong>« S’inscrire avec un numéro de téléphone »</strong>,</li><li>ou une adresse e-mail et un mot de passe via le formulaire.</li></ul>Dans tous les cas, vous indiquez votre nom, votre date de naissance et le pays dont vous acceptez les documents juridiques. Après une inscription par e-mail, vous devez activer votre compte avec le lien contenu dans l’e-mail que nous vous envoyons.',
            ],
            'password-rules' => [
                'question' => 'Quel mot de passe dois-je choisir ?',
                'answer' => 'Au moins 8 caractères, dont une minuscule, une majuscule, un chiffre et un caractère spécial (par exemple !, @, #). Nous stockons votre mot de passe sous forme chiffrée : même nous ne pouvons pas le voir.',
            ],
            'why-birthdate' => [
                'question' => 'Pourquoi dois-je indiquer ma date de naissance ?',
                'answer' => 'Pour vérifier que vous êtes majeur. Les autres utilisateurs ne voient pas votre date de naissance. Elle ne peut pas être modifiée par la suite, saisissez-la donc avec soin.',
            ],
            'wrong-birthdate' => [
                'question' => 'J’ai saisi une mauvaise date de naissance. Peut-elle être corrigée ?',
                'answer' => 'Pas depuis le site, car la date de naissance ne peut plus être modifiée après l’inscription. Écrivez-nous via la page <strong>« Signaler un problème »</strong> (catégorie « Profil ») et nous la corrigerons après justification de la bonne date.',
            ],
            'minimum-age-error' => [
                'question' => 'Pourquoi est-il indiqué que je dois avoir au moins X ans ?',
                'answer' => 'Pour vous inscrire, vous devez avoir atteint l’âge de la majorité du pays (ou de l’État) choisi. Il est de :min_age ans par défaut, mais plus élevé à certains endroits, par exemple 19 ou 21 ans dans certains États américains et provinces canadiennes. Si vous ne l’avez pas encore atteint, vous ne pouvez malheureusement pas vous inscrire.',
            ],
            'which-country' => [
                'question' => 'Quel pays choisir lors de l’inscription ?',
                'answer' => 'Le pays où vous vivez. Il détermine la version de la politique de confidentialité et des conditions générales qui s’applique à vous. Par défaut, le site vous propose un pays en fonction de votre position actuelle.',
            ],
            'email-taken' => [
                'question' => 'Il est indiqué qu’un compte existe déjà pour mon adresse e-mail. Que faire ?',
                'answer' => 'Quelqu’un s’est déjà inscrit avec cette adresse e-mail. Vos options :<ul><li>connectez-vous sur la page <strong>« Connexion »</strong>,</li><li>si vous ne vous souvenez plus de votre mot de passe (ou n’en avez jamais eu parce que vous vous êtes inscrit avec Google, Facebook ou un numéro de téléphone), demandez-en un nouveau via le lien <strong>« Mot de passe oublié ? »</strong>,</li><li>ou connectez-vous sans mot de passe avec le bouton <strong>« Se connecter avec un lien par e-mail »</strong>.</li></ul>',
            ],
            'email-rejected' => [
                'question' => 'Pourquoi mon adresse e-mail n’est-elle pas acceptée ?',
                'answer' => 'Vérifiez que vous l’avez saisie sans erreur. Il n’est pas possible de s’inscrire avec une adresse d’un fournisseur d’e-mails temporaires (jetables), ni avec une adresse bloquée pour abus. Utilisez votre véritable adresse e-mail, que vous consultez régulièrement : c’est là que nous envoyons les messages importants concernant votre compte.',
            ],
            'social-registration' => [
                'question' => 'Puis-je m’inscrire avec un compte Google ou Facebook ?',
                'answer' => 'Oui. Google ou Facebook ne nous transmettent que votre identifiant et votre adresse e-mail, pas votre nom ni votre photo de profil, et nous ne publions jamais rien en votre nom. Après la connexion, il vous reste à indiquer votre nom, votre date de naissance et votre pays et à accepter les documents ; si le fournisseur n’a pas transmis votre adresse e-mail, nous vous la demandons également. Si vous avez déjà un compte confirmé avec la même adresse e-mail, nous y associons automatiquement le compte Google ou Facebook.',
            ],
            'social-email-exists' => [
                'question' => 'Lors de l’inscription avec Google ou Facebook, il est indiqué qu’un compte existe déjà pour l’adresse e-mail. Pourquoi ?',
                'answer' => 'Un compte existe déjà avec cette adresse e-mail, mais celle-ci n’a pas encore été confirmée. Pour des raisons de sécurité, nous n’associons pas automatiquement les deux modes de connexion dans ce cas. Connectez-vous au compte existant (avec votre mot de passe ou un lien par e-mail, ce qui confirme l’adresse en même temps) ; ensuite, la connexion via Google ou Facebook sera automatiquement associée à ce compte.',
            ],
            'phone-registration' => [
                'question' => 'Puis-je m’inscrire avec mon numéro de téléphone ?',
                'answer' => 'Oui, si vous voyez le bouton du numéro de téléphone sur la page de connexion ou d’inscription. Saisissez votre numéro de mobile et le code reçu par SMS ; si vous n’avez pas encore de compte, indiquez ensuite votre nom, votre date de naissance, votre adresse e-mail et votre pays. Vous devez confirmer l’adresse e-mail avec le lien que nous envoyons. Pour le moment, nous ne pouvons envoyer des SMS qu’aux numéros mobiles de certains pays (par exemple la Hongrie).',
            ],
            'robot-check' => [
                'question' => 'L’inscription échoue avec une erreur « vous n’êtes pas un robot » ou à cause de trop nombreuses tentatives. Que faire ?',
                'answer' => 'Rechargez la page et réessayez. Si vous utilisez un bloqueur de publicités ou de suivi, ou un VPN, désactivez-le temporairement. Seules quelques tentatives d’inscription par minute sont autorisées depuis un même réseau : si vous avez atteint cette limite, patientez une minute.',
            ],
            'marketing-consent' => [
                'question' => 'Dois-je obligatoirement accepter le consentement marketing ?',
                'answer' => 'Non. L’acceptation de la politique de confidentialité et des conditions générales est obligatoire, mais le consentement marketing est facultatif : vous pouvez utiliser pleinement le site sans lui. Si une déclaration marketing est publiée, vous pourrez ensuite la donner ou la retirer à tout moment sur la carte <strong>« Consentement marketing »</strong> de la page <strong>« Mon compte »</strong>.',
            ],
        ],
    ],

    'activation' => [
        'title' => 'Activation du compte (confirmation de l’e-mail)',
        'items' => [
            'why-verify' => [
                'question' => 'Pourquoi dois-je confirmer mon adresse e-mail ?',
                'answer' => 'Cela nous permet de savoir que l’adresse vous appartient vraiment et que vous seul recevez les e-mails concernant votre compte. Tant que vous ne l’avez pas confirmée, vous n’avez accès, après la connexion, qu’à la page de confirmation, à la page <strong>« Mon compte »</strong> (par exemple pour corriger une adresse e-mail mal saisie), à la demande d’un nouveau mot de passe et au signalement d’un problème. Si vous avez besoin d’aide, écrivez-nous via la page <strong>« Signaler un problème »</strong>, catégorie « Activation du compte », que vous soyez connecté ou non.',
            ],
            'email-not-received' => [
                'question' => 'Je n’ai pas reçu l’e-mail de confirmation. Que faire ?',
                'answer' => '<ul><li>Patientez quelques minutes et vérifiez aussi vos dossiers de courrier indésirable (spam) et « Promotions ».</li><li>Sur la page de confirmation, vérifiez que nous l’avons envoyé à la bonne adresse (« Nous avons envoyé le lien de confirmation à : »). Si vous avez fait une faute de frappe, vous pouvez la corriger sur la page <strong>« Mon compte »</strong>.</li><li>Demandez un nouvel e-mail avec le bouton <strong>« Demander un nouveau lien »</strong>.</li><li>S’il n’arrive toujours pas, utilisez le lien <strong>« demandez un nouveau mot de passe »</strong> sur la page de confirmation, ou déconnectez-vous et connectez-vous avec un lien par e-mail : les deux activent aussi votre compte.</li></ul>',
            ],
            'link-expired' => [
                'question' => 'Le lien de confirmation a expiré ou ne fonctionne pas. Que faire ?',
                'answer' => 'Le lien de confirmation est valable :verify_link_minutes minutes. Connectez-vous et demandez-en un nouveau avec le bouton <strong>« Demander un nouveau lien »</strong> sur la page de confirmation. Utilisez toujours le lien du dernier e-mail reçu.',
            ],
            'typo-in-email' => [
                'question' => 'J’ai fait une faute de frappe dans mon adresse e-mail lors de l’inscription. Que faire ?',
                'answer' => 'Inutile de vous réinscrire : la page <strong>« Mon compte »</strong> est accessible avant la confirmation aussi. Une fois connecté, cliquez sur votre nom, ouvrez <strong>« Mon compte »</strong>, saisissez la bonne adresse dans la section <strong>« Adresse e-mail »</strong> et confirmez avec votre mot de passe. Nous envoyons un lien de confirmation à la nouvelle adresse : lorsque vous cliquez dessus, l’adresse est modifiée et votre compte est activé en même temps. En cas de difficulté, écrivez-nous via la page <strong>« Signaler un problème »</strong>, catégorie « Activation du compte ».',
            ],
            'other-device' => [
                'question' => 'J’ai ouvert le lien de confirmation sur un autre appareil ou navigateur. Est-ce un problème ?',
                'answer' => 'Non. Le lien de confirmation fonctionne sur n’importe quel appareil, même sans être connecté. Après la confirmation, vous arrivez sur la page de connexion (ou sur la page d’accueil si vous y êtes connecté).',
            ],
            'resend-limit' => [
                'question' => 'Combien de fois puis-je demander un nouvel e-mail de confirmation ?',
                'answer' => 'Quelques fois par minute. Si vous obtenez un message « trop de tentatives », patientez une minute. Envoyer plus d’e-mails n’accélère pas la livraison : vérifiez plutôt votre dossier de courrier indésirable.',
            ],
            'social-phone-verification' => [
                'question' => 'Dois-je aussi confirmer mon adresse e-mail si je me suis inscrit avec Google, Facebook ou un numéro de téléphone ?',
                'answer' => 'Avec Google ou Facebook, généralement pas, car le fournisseur a déjà confirmé votre adresse ; mais s’il ne l’a pas transmise (et que vous l’avez saisie vous-même), vous devez la confirmer. En cas d’inscription par téléphone, vous devez toujours confirmer l’adresse e-mail indiquée avec le lien que nous envoyons.',
            ],
        ],
    ],

    'login' => [
        'title' => 'Connexion',
        'items' => [
            'login-methods' => [
                'question' => 'De quelles façons puis-je me connecter ?',
                'answer' => 'Sur la page <strong>« Connexion »</strong> :<ul><li>avec votre adresse e-mail et votre mot de passe,</li><li>avec un compte Google ou Facebook,</li><li>sans mot de passe, avec un lien à usage unique envoyé par e-mail,</li><li>avec votre numéro de téléphone et un code SMS, si cette option est disponible.</li></ul>Les modes associés à votre compte sont visibles dans la section <strong>« Modes de connexion »</strong> de la page <strong>« Mon compte »</strong>.',
            ],
            'wrong-credentials' => [
                'question' => 'J’obtiens l’erreur « Ces identifiants ne correspondent pas à nos enregistrements. » Que faire ?',
                'answer' => 'Vérifiez votre adresse e-mail et votre mot de passe (ainsi que la touche Verr. Maj.) : l’icône en forme d’œil à côté du champ du mot de passe vous permet de voir ce que vous avez saisi. Si votre compte a été créé par une inscription avec Google, Facebook ou un numéro de téléphone, il n’a pas de mot de passe : connectez-vous de la même manière ou définissez un mot de passe via le lien <strong>« Mot de passe oublié ? »</strong>.',
            ],
            'too-many-attempts' => [
                'question' => 'J’obtiens le message « Trop de tentatives de connexion. » Qu’est-ce que cela signifie ?',
                'answer' => 'Après quelques tentatives échouées, nous bloquons temporairement les nouvelles tentatives pour protéger votre compte. Attendez le délai indiqué dans le message (généralement une minute), ou connectez-vous entre-temps avec un lien par e-mail ou demandez un nouveau mot de passe.',
            ],
            'forgot-password' => [
                'question' => 'J’ai oublié mon mot de passe. Comment en définir un nouveau ?',
                'answer' => 'Sur la page de connexion, cliquez sur le lien <strong>« Mot de passe oublié ? »</strong>, saisissez votre adresse e-mail et cliquez sur <strong>« Envoyer le lien de réinitialisation du mot de passe »</strong>. Le lien contenu dans l’e-mail est valable :reset_link_minutes minutes. Après l’enregistrement du nouveau mot de passe, nous vous connectons automatiquement et, si votre compte n’était pas encore activé, nous l’activons aussi.',
            ],
            'reset-email-not-received' => [
                'question' => 'L’e-mail de réinitialisation du mot de passe n’arrive pas. Que faire ?',
                'answer' => 'Vérifiez votre dossier de courrier indésirable et assurez-vous d’avoir saisi l’adresse utilisée lors de l’inscription (si aucun compte n’existe pour cette adresse, la page vous l’indique). Vous pouvez demander un nouvel e-mail après environ une minute. Si votre compte a été créé via Google, Facebook ou un numéro de téléphone avec une autre adresse e-mail, essayez avec cette adresse.',
            ],
            'reset-link-invalid' => [
                'question' => '« Ce jeton de réinitialisation de mot de passe est invalide. » Que faire ?',
                'answer' => 'Le lien a expiré (après :reset_link_minutes minutes), a déjà été utilisé, ou vous en avez demandé un plus récent entre-temps. Demandez un nouveau lien sur la page <strong>« Mot de passe oublié ? »</strong> et utilisez toujours celui du dernier e-mail.',
            ],
            'login-link' => [
                'question' => 'Comment fonctionne la connexion avec un lien par e-mail ?',
                'answer' => 'Cliquez sur le bouton <strong>« Se connecter avec un lien par e-mail »</strong>, saisissez votre adresse e-mail et nous vous envoyons un lien de connexion. Le lien est valable :login_link_minutes minutes et ne peut être utilisé qu’une seule fois ; lorsque vous en demandez un nouveau, le précédent n’est plus valable. Ouvrez-le dans le navigateur ou sur l’appareil où vous souhaitez vous connecter, puis cliquez sur le bouton <strong>« Se connecter »</strong> (c’est nécessaire car certaines messageries ouvrent automatiquement les liens). Cela fonctionne aussi pour les comptes créés avec Google, Facebook ou un numéro de téléphone, et active en même temps un compte pas encore activé.',
            ],
            'login-link-not-received' => [
                'question' => 'Je n’ai pas reçu le lien de connexion. Que faire ?',
                'answer' => 'Pour des raisons de sécurité, nous affichons le même message même si aucun compte n’existe pour cette adresse ; dans ce cas, nous n’envoyons pas d’e-mail. Vérifiez l’adresse et votre dossier de courrier indésirable ; après :login_link_resend_seconds secondes, vous pouvez demander un nouveau lien avec le bouton <strong>« Envoyer un nouveau lien »</strong>, ou saisir une autre adresse avec le bouton <strong>« Utiliser une autre adresse e-mail »</strong>.',
            ],
            'login-link-invalid' => [
                'question' => '« Ce lien de connexion n’est pas valide, a expiré ou a déjà été utilisé. » Que faire ?',
                'answer' => 'Demandez un nouveau lien : seul le dernier lien demandé est valable, pendant :login_link_minutes minutes et une seule fois. Cliquez sur le bouton <strong>« Se connecter »</strong> dans le même navigateur que celui où vous avez ouvert le lien.',
            ],
            'phone-login' => [
                'question' => 'Comment me connecter avec mon numéro de téléphone ?',
                'answer' => 'Si cette option est disponible, cliquez sur le bouton <strong>« Se connecter ou s’inscrire par téléphone »</strong> et saisissez votre numéro de mobile au format international (+36 30 123 4567) ou national. Le code reçu par SMS est valable :sms_code_minutes minutes et ne peut être utilisé qu’une fois. Vous ne pouvez vous connecter ainsi à un compte existant que si vous y avez ajouté ce numéro au préalable (<strong>« Mon compte »</strong> → <strong>« Ajouter un numéro de téléphone »</strong>) ; sinon, vous pouvez créer un nouveau compte après avoir saisi le code.',
            ],
            'sms-not-received' => [
                'question' => 'Le code SMS n’arrive pas. Que faire ?',
                'answer' => '<ul><li>Vérifiez que vous avez saisi le bon numéro et que vous avez du réseau.</li><li>Après :sms_resend_seconds secondes, demandez un nouveau code avec le bouton <strong>« Envoyer un nouveau code »</strong>.</li><li>Nous envoyons au maximum :sms_daily_limit SMS au même numéro en 24 heures : si vous avez atteint cette limite, réessayez demain ou connectez-vous autrement.</li><li>Si vous obtenez le message « Nous ne pouvons pas envoyer de SMS vers ce pays pour le moment. », le pays de votre numéro n’est pas pris en charge.</li></ul>',
            ],
            'sms-code-invalid' => [
                'question' => '« Le code est incorrect ou a expiré. » Que faire ?',
                'answer' => 'Saisissez toujours le dernier code reçu, dans un délai de :sms_code_minutes minutes. Après quelques tentatives erronées, le code n’est plus valable : demandez-en alors un nouveau avec le bouton <strong>« Envoyer un nouveau code »</strong>.',
            ],
            'social-login-failed' => [
                'question' => 'La connexion avec Google ou Facebook ne fonctionne pas. Que faire ?',
                'answer' => 'Si vous obtenez le message « Échec de la connexion, veuillez réessayer. » : autorisez les cookies et les fenêtres contextuelles, n’interrompez pas l’écran d’autorisation de Google/Facebook et vérifiez que vous êtes connecté au bon compte Google ou Facebook. Réessayez, ou connectez-vous avec un lien par e-mail. Si vous vous êtes inscrit auparavant avec un mot de passe et la même adresse sans l’avoir encore confirmée, vous devez d’abord la confirmer.',
            ],
            'password-for-social-account' => [
                'question' => 'Je me suis inscrit avec Google (ou Facebook, ou un téléphone), mais je voudrais aussi me connecter avec un mot de passe. Comment faire ?',
                'answer' => 'Sur la page <strong>« Mon compte »</strong>, dans la section <strong>« Définir un mot de passe »</strong> : nous confirmons d’abord votre identité avec un code envoyé par e-mail, puis vous pouvez définir un mot de passe. Vous pouvez aussi passer par le lien <strong>« Mot de passe oublié ? »</strong>. Vous pourrez ensuite vous connecter aussi avec votre adresse e-mail et votre mot de passe.',
            ],
            'remember-me' => [
                'question' => 'Que signifie « Se souvenir de moi » ?',
                'answer' => 'Si cette case est cochée, vous restez connecté sur cet appareil même après avoir fermé le navigateur, sans devoir vous reconnecter à chaque fois. Ne l’activez que sur votre propre appareil, jamais sur un ordinateur partagé ou public.',
            ],
            'logout' => [
                'question' => 'Comment me déconnecter ?',
                'answer' => 'Cliquez sur votre nom en haut à droite, puis sur <strong>« Déconnexion »</strong> en bas du menu. Déconnectez-vous toujours sur un appareil partagé.',
            ],
            'redirected-after-login' => [
                'question' => 'Après la connexion, j’arrive sur une autre page au lieu de la page d’accueil. Pourquoi ?',
                'answer' => 'Vous devez d’abord effectuer quelques étapes : confirmer votre adresse e-mail, compléter votre profil ou accepter une nouvelle version des documents juridiques. Si vous voyez la page « Votre compte est suspendu », lisez la section « Suspension et recours » ; si vous voyez la page « Cette région est temporairement indisponible », lisez la section « Voyages et changement de région ».',
            ],
        ],
    ],

    'profile' => [
        'title' => 'Profil',
        'items' => [
            'change-nickname' => [
                'question' => 'Comment changer mon nom ?',
                'answer' => 'Cliquez sur votre nom, puis sur <strong>« Mon profil »</strong>, modifiez le champ <strong>« Nom »</strong> et cliquez sur <strong>« Enregistrer »</strong>. Vous pouvez le changer à tout moment.',
            ],
            'upload-photo' => [
                'question' => 'Comment télécharger une photo de profil ?',
                'answer' => 'Dans la section <strong>« Photo de profil »</strong> de la page <strong>« Mon profil »</strong>, glissez une image ou cliquez pour la sélectionner. Réglez le recadrage rond avec le curseur <strong>« Zoom »</strong> et en déplaçant l’image, puis cliquez sur <strong>« Enregistrer »</strong>. Formats acceptés : JPG, PNG, GIF, BMP, WEBP et AVIF, jusqu’à 8 Mo et 2048 × 2048 pixels.',
            ],
            'photo-upload-failed' => [
                'question' => '« Impossible de charger l’image. » Quel peut être le problème ?',
                'answer' => '<ul><li>L’image est trop grande : au maximum 8 Mo et 2048 × 2048 pixels. Réduisez-la ou faites-en une capture d’écran.</li><li>Le format n’est pas pris en charge (par exemple les photos HEIC de l’iPhone) : enregistrez-la en JPG.</li><li>Vous avez téléchargé trop d’images en peu de temps : patientez quelques minutes.</li></ul>',
            ],
            'photo-rules' => [
                'question' => 'Quel type de photo puis-je télécharger ?',
                'answer' => 'Uniquement une photo convenable de vous-même. Les images montrant de la nudité, de la violence ou un contenu choquant, ainsi que les photos d’autres personnes, sont interdites. Les utilisateurs peuvent signaler de tels profils, et une infraction aux règles peut entraîner la suspension du compte.',
            ],
            'change-birthdate' => [
                'question' => 'Puis-je modifier ma date de naissance ?',
                'answer' => 'Non, la date de naissance ne peut pas être modifiée après l’inscription. Si vous vous êtes trompé, écrivez-nous via la page <strong>« Signaler un problème »</strong>, catégorie « Profil ».',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Notifications',
        'items' => [
            'enable-push' => [
                'question' => 'Comment activer les notifications push ?',
                'answer' => 'Cliquez sur votre nom, ouvrez <strong>« Notifications »</strong> et activez l’interrupteur <strong>« Notifications push »</strong> ; votre navigateur demande l’autorisation : choisissez « Autoriser ». Le réglage s’applique par navigateur : vous devez l’activer séparément sur chaque appareil.',
            ],
            'push-denied' => [
                'question' => 'Il est indiqué que les notifications de ce site sont bloquées dans mon navigateur. Que faire ?',
                'answer' => 'Vous avez refusé l’autorisation auparavant. Cliquez sur l’icône du cadenas à côté de la barre d’adresse, autorisez les notifications dans les paramètres du site, puis rechargez la page. Vérifiez aussi les réglages de notification de votre système d’exploitation (par exemple le mode « Ne pas déranger »).',
            ],
            'push-unsupported' => [
                'question' => 'Pourquoi ne puis-je pas activer les notifications push ?',
                'answer' => 'Les notifications push nécessitent une connexion sécurisée (https://) et un navigateur qui les prend en charge. Sur iPhone et iPad, les navigateurs ne prennent en charge les notifications push web que de manière limitée ; il peut donc être impossible de les y activer. Si le site indique que la fonction n’est pas configurée, elle est temporairement indisponible : réessayez plus tard.',
            ],
            'push-not-arriving' => [
                'question' => 'J’ai activé les notifications push, mais je n’en reçois aucune. Que faire ?',
                'answer' => '<ul><li>Vérifiez que l’autorisation du navigateur n’a pas été révoquée (icône du cadenas).</li><li>Désactivez le mode « Ne pas déranger » ou le mode économie d’énergie de votre système.</li><li>Sur ordinateur, le navigateur doit être ouvert.</li><li>Désactivez puis réactivez l’interrupteur <strong>« Notifications push »</strong>.</li></ul>',
            ],
            'disable-push' => [
                'question' => 'Comment désactiver les notifications push ?',
                'answer' => 'Avec l’interrupteur <strong>« Notifications push »</strong> de la page <strong>« Notifications »</strong> : nous n’envoyons ensuite plus de notifications push à cet appareil. L’autorisation du navigateur reste active ; si vous souhaitez aussi la retirer, utilisez l’icône du cadenas à côté de la barre d’adresse. Si vous bloquez les notifications dans le navigateur, l’interrupteur suit automatiquement.',
            ],
            'emails' => [
                'question' => 'Quels e-mails envoyez-vous ?',
                'answer' => 'Uniquement des e-mails liés à votre compte : confirmation de l’e-mail, lien de connexion, réinitialisation du mot de passe, changement d’adresse e-mail, codes de confirmation, problèmes de paiement et confirmation de paiement, factures, confirmation de rétractation, réponses à vos signalements, résultat de vos signalements, suspension et décisions sur les recours. Ils ne peuvent pas être désactivés. Nous ne pouvons vous envoyer d’e-mails publicitaires qu’avec votre consentement marketing distinct. Vous pouvez retirer votre consentement marketing à tout moment sur la page <strong>« Mon compte »</strong>.',
            ],
        ],
    ],

    'account' => [
        'title' => 'Paramètres du compte',
        'items' => [
            'where-settings' => [
                'question' => 'Où trouver les paramètres de mon compte ?',
                'answer' => 'Cliquez sur votre nom en haut à droite, puis sur <strong>« Mon compte »</strong>. Vous y gérez votre adresse e-mail, vos modes de connexion, votre mot de passe, l’apparence et la langue, les utilisateurs bloqués et votre consentement marketing, et pouvez télécharger vos données et supprimer votre compte.',
            ],
            'change-email' => [
                'question' => 'Comment changer mon adresse e-mail ?',
                'answer' => 'Dans la section <strong>« Adresse e-mail »</strong> de la page <strong>« Mon compte »</strong>, saisissez deux fois la nouvelle adresse (et, pour un compte avec mot de passe, votre mot de passe actuel), puis cliquez sur <strong>« Changer l’adresse e-mail »</strong>. Le lien envoyé à la nouvelle adresse est valable 60 minutes ; le changement ne prend effet qu’en cliquant sur ce lien, d’ici là votre ancienne adresse reste active. Vous pouvez annuler un changement en cours avec le bouton <strong>« Annuler »</strong>.',
            ],
            'email-change-link' => [
                'question' => 'L’e-mail de confirmation n’est pas arrivé à ma nouvelle adresse ou le lien a expiré. Que faire ?',
                'answer' => 'Vérifiez votre dossier de courrier indésirable et que vous avez bien saisi l’adresse. Le lien est valable 60 minutes : s’il a expiré, saisissez de nouveau la nouvelle adresse. Si un autre compte utilise entre-temps cette adresse, le changement ne peut pas être finalisé ; indiquez alors une autre adresse.',
            ],
            'change-password' => [
                'question' => 'Comment changer mon mot de passe ?',
                'answer' => 'Dans la section <strong>« Mot de passe »</strong> de la page <strong>« Mon compte »</strong>, saisissez votre mot de passe actuel, puis deux fois le nouveau, et cliquez sur <strong>« Changer le mot de passe »</strong>. Le nouveau mot de passe doit comporter au moins 8 caractères, dont des minuscules et des majuscules, un chiffre et un caractère spécial.',
            ],
            'set-password' => [
                'question' => 'Je me connecte sans mot de passe. Comment en définir un ?',
                'answer' => 'Dans la section <strong>« Définir un mot de passe »</strong> de la page <strong>« Mon compte »</strong>, cliquez d’abord sur le bouton de confirmation par code e-mail : nous envoyons un code à 6 chiffres à votre adresse e-mail (valable :confirm_code_minutes minutes). Après avoir saisi le code, saisissez deux fois le nouveau mot de passe et cliquez sur <strong>« Définir le mot de passe »</strong>. Vous pourrez ensuite vous connecter aussi avec votre adresse e-mail et votre mot de passe.',
            ],
            'reconfirm-identity' => [
                'question' => 'Pourquoi le site me redemande-t-il mon mot de passe, ou m’envoie-t-il un code par e-mail ?',
                'answer' => 'Avant les actions sensibles (changer l’adresse e-mail, modifier ou définir un mot de passe, supprimer le compte), nous vérifions de nouveau, par sécurité, que c’est bien vous : avec votre mot de passe pour les comptes qui en ont un, ou avec un code envoyé par e-mail pour les comptes sans mot de passe. Ensuite, nous ne vous le redemandons pas pendant :reconfirm_minutes minutes. Après trop de codes erronés, vous ne pouvez plus réessayer pendant :confirm_lockout_minutes minutes.',
            ],
            'sign-in-methods' => [
                'question' => 'Où voir de quelles façons je peux me connecter ?',
                'answer' => 'Dans la section <strong>« Modes de connexion »</strong> de la page <strong>« Mon compte »</strong> : adresse e-mail et mot de passe, compte Google, compte Facebook, ainsi que votre numéro de téléphone (partiellement masqué), avec la date d’association de chacun.',
            ],
            'link-social' => [
                'question' => 'Comment associer mon compte à mon compte Google ou Facebook ?',
                'answer' => 'Déconnectez-vous, puis connectez-vous avec Google ou Facebook sur la page de connexion. Si l’adresse e-mail de votre compte Google ou Facebook est la même que celle de votre compte (et qu’elle est déjà confirmée), nous les associons automatiquement. Avec une autre adresse e-mail, un nouveau compte serait créé : dans ce cas, ne terminez pas l’inscription.',
            ],
            'unlink-social' => [
                'question' => 'Puis-je dissocier mon compte Google ou Facebook ?',
                'answer' => 'Oui. Dans la section <strong>« Modes de connexion »</strong> de la page <strong>« Mon compte »</strong>, cliquez sur <strong>« Dissocier »</strong> à côté du compte Google ou Facebook et confirmez. Ce n’est possible que s’il vous reste un autre mode de connexion (mot de passe, autre compte social, numéro de téléphone ou lien de connexion par e-mail) ; sinon, définissez d’abord un mot de passe. Attention : si vous vous reconnectez plus tard avec le même compte Google ou Facebook, votre compte y sera de nouveau associé. Si vous souhaitez aussi retirer l’accès côté Google ou Facebook, faites-le là-bas, dans les autorisations des applications.',
            ],
            'add-phone' => [
                'question' => 'Comment ajouter un numéro de téléphone à mon compte ?',
                'answer' => 'Si la connexion par téléphone est disponible, cliquez sur le bouton <strong>« Ajouter un numéro de téléphone »</strong> dans la section <strong>« Modes de connexion »</strong> de la page <strong>« Mon compte »</strong>, saisissez le numéro, puis le code reçu par SMS, et cliquez sur <strong>« Vérifier et enregistrer »</strong>. Nous n’utilisons le numéro que pour la connexion, le stockons chiffré, et les autres utilisateurs ne le voient pas.',
            ],
            'phone-taken' => [
                'question' => '« Ce numéro de téléphone appartient déjà à un autre compte. » Que faire ?',
                'answer' => 'Un numéro ne peut appartenir qu’à un seul compte. Si l’autre compte vous appartient aussi, retirez-y le numéro, puis ajoutez-le à celui-ci. S’il ne vous appartient pas, écrivez-nous via la page <strong>« Signaler un problème »</strong>.',
            ],
            'remove-phone' => [
                'question' => 'Comment supprimer ou changer mon numéro de téléphone ?',
                'answer' => 'Sur la page <strong>« Mon compte »</strong>, cliquez sur le bouton <strong>« Retirer »</strong> à côté du numéro de téléphone et confirmez. Le numéro est alors supprimé de votre compte et vous ne pouvez plus vous connecter par SMS. Pour utiliser un nouveau numéro, ajoutez-le ensuite avec le bouton <strong>« Ajouter un numéro de téléphone »</strong>.',
            ],
            'export-data' => [
                'question' => 'Comment télécharger mes données ?',
                'answer' => 'Avec le bouton <strong>« Télécharger mes données »</strong> de la page <strong>« Mon compte »</strong>, vous obtenez un fichier JSON contenant les données enregistrées pour votre compte : profil, modes de connexion, déclarations juridiques acceptées, coordonnées de facturation, factures, abonnements et historique des paiements. Vous pouvez le demander au maximum 3 fois par heure.',
            ],
            'delete-account' => [
                'question' => 'Comment supprimer mon compte ?',
                'answer' => 'En bas de la page <strong>« Mon compte »</strong>, dans la section <strong>« Zone de danger »</strong>, cliquez sur <strong>« Supprimer le compte »</strong>, lisez les informations, cochez la case confirmant que vous les avez comprises et validez (nous pouvons vous demander votre mot de passe ou un code par e-mail). Vos données personnelles (nom, adresse e-mail, numéro de téléphone, profil, photo) sont supprimées ou anonymisées, et vous ne pouvez plus vous connecter. La suppression est irréversible.',
            ],
            'delete-what-remains' => [
                'question' => 'Que conservez-vous à mon sujet après la suppression de mon compte ?',
                'answer' => 'Nous devons conserver les factures et les données des transactions de paiement en raison des obligations comptables. Si votre compte a effectué des achats, nous conservons, pour lutter contre les abus, une empreinte irréversible (hash) de votre adresse e-mail et de votre carte bancaire pendant :abuse_retention_months mois.',
            ],
            'delete-with-subscription' => [
                'question' => 'Qu’advient-il de mon abonnement si je supprime mon compte ?',
                'answer' => 'La suppression met fin immédiatement à votre abonnement, et la période restante déjà payée n’est pas remboursée. Si moins de :withdrawal_days jours se sont écoulés depuis votre achat et que vous souhaitez exercer votre droit de rétractation, faites-le <strong>avant</strong> la suppression, sur la page <strong>« Mes abonnements »</strong> : après la suppression, nous ne pourrons plus vous identifier. Si vous ne voulez simplement plus payer, il suffit d’annuler l’abonnement.',
            ],
            're-register' => [
                'question' => 'Puis-je me réinscrire avec la même adresse e-mail après la suppression de mon compte ?',
                'answer' => 'Oui. Toutefois, si votre compte supprimé avait effectué des achats, nous n’accordons pas de nouveau remboursement en libre-service au nouveau compte pendant :abuse_retention_months mois (votre droit légal de rétractation reste intact : dans ce cas, écrivez au service client).',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Formules et abonnement',
        'items' => [
            'plans' => [
                'question' => 'Quelles formules existent et que proposent-elles ?',
                'answer' => '<ul><li><strong>Free :</strong> les fonctionnalités de base.</li><li><strong>Standard</strong>, <strong>Premium</strong> et <strong>Platinum :</strong> des limites de plus en plus élevées et des fonctionnalités supplémentaires.</li></ul>Vous pouvez voir les prix mensuels actuels dans votre devise sur la page des formules.',
            ],
            'how-to-subscribe' => [
                'question' => 'Comment m’abonner ?',
                'answer' => 'Cliquez sur votre nom, puis sur <strong>« Mes abonnements »</strong> et sur le bouton <strong>« Voir les formules »</strong>. Sélectionnez une formule avec le bouton <strong>« Choisir le forfait »</strong> ; si vous n’avez pas encore saisi vos coordonnées de facturation, nous vous les demandons d’abord, puis vous payez sur la page de paiement sécurisée de Stripe. Nous vous redirigeons ensuite ; le traitement du paiement prend généralement quelques secondes.',
            ],
            'renewal' => [
                'question' => 'Comment l’abonnement se renouvelle-t-il ?',
                'answer' => 'Chaque mois, automatiquement, avec le même moyen de paiement, jusqu’à ce que vous l’annuliez. Nous émettons une facture pour chaque renouvellement, que vous retrouvez aussi sur la page <strong>« Mes factures »</strong>.',
            ],
            'upgrade' => [
                'question' => 'Comment passer à une formule supérieure ?',
                'answer' => 'Sur la page des formules, choisissez la formule supérieure avec le bouton <strong>« Choisir le forfait »</strong>. Nous ne facturons alors immédiatement que la différence de prix entre les deux formules pour la période restante, et non le nouveau prix complet, et le nouveau quota s’applique tout de suite. Votre date de renouvellement ne change pas.',
            ],
            'downgrade' => [
                'question' => 'Comment passer à une formule inférieure ?',
                'answer' => 'Il n’est pas possible de passer directement à une formule inférieure ou identique. Annulez votre abonnement actuel (il reste actif jusqu’à la fin de la période), puis choisissez ensuite la formule inférieure sur la page des formules.',
            ],
            'cancel' => [
                'question' => 'Comment annuler mon abonnement ?',
                'answer' => 'Sur la page <strong>« Mes abonnements »</strong>, cliquez sur <strong>« Annuler l’abonnement »</strong> et confirmez. Votre abonnement reste actif jusqu’à la fin de la période payée (« annulé - actif jusqu’au date »), puis il n’est pas renouvelé et nous ne vous débitons plus. Vous pouvez aussi l’annuler sur la page de Stripe via le bouton <strong>« Gérer le moyen de paiement »</strong>.',
            ],
            'undo-cancel' => [
                'question' => 'J’ai changé d’avis après l’annulation. Puis-je l’annuler ?',
                'answer' => 'Il n’y a pas de bouton dédié. Un abonnement annulé reste valable jusqu’à la fin de la période payée ; si vous passez à une formule supérieure d’ici là, l’abonnement redevient à renouvellement automatique. Une fois la période terminée, vous pouvez vous abonner de nouveau à n’importe quelle formule sur la page des formules.',
            ],
            'subscription-ended' => [
                'question' => 'Que se passe-t-il à la fin de mon abonnement ?',
                'answer' => 'Vous revenez aux quotas de la formule Free.',
            ],
            'refund' => [
                'question' => 'Puis-je obtenir un remboursement ?',
                'answer' => 'Pour un abonnement actif et non annulé, avec le bouton <strong>« Demander un remboursement »</strong> de la page <strong>« Mes abonnements »</strong> : nous remboursons le montant proportionnel à la partie restante de la période en cours, et votre abonnement prend fin immédiatement. Si la période est déjà terminée, il n’y a rien à rembourser. Si un compte ayant effectué des achats a déjà été associé à votre adresse e-mail ou à votre carte bancaire, nous ne pouvons pas accorder de remboursement en libre-service : dans ce cas, écrivez au service client.',
            ],
            'withdrawal' => [
                'question' => 'Puis-je me rétracter de l’achat au titre du droit de rétractation de 14 jours ?',
                'answer' => 'Si votre adresse de facturation (ou, à défaut, le pays indiqué à l’inscription) se trouve dans l’Union européenne, oui, dans les :withdrawal_days jours suivant la souscription : sur la page <strong>« Mes abonnements »</strong>, cliquez sur <strong>« Je me rétracte du contrat »</strong> et confirmez. Votre abonnement prend fin immédiatement, nous remboursons l’intégralité du montant payé sans déduction sur le moyen de paiement utilisé (selon votre banque, il apparaît sous quelques jours) et nous vous envoyons une confirmation par e-mail. Une fois envoyée, la rétractation ne peut pas être annulée.',
            ],
            'withdrawal-not-visible' => [
                'question' => 'Je ne vois pas le bouton « Je me rétracte du contrat ». Pourquoi ?',
                'answer' => 'Le bouton n’apparaît que si vous avez un abonnement actif, souscrit il y a moins de :withdrawal_days jours, que votre adresse de facturation se trouve dans l’Union européenne et que vous n’avez pas encore envoyé de rétractation pour cet abonnement. Si vous pensez y avoir droit, écrivez-nous via la page <strong>« Signaler un problème »</strong>.',
            ],
            'withdrawal-manual' => [
                'question' => 'Après la rétractation, il est indiqué que le remboursement est en cours de traitement. Quand le recevrai-je ?',
                'answer' => 'Dans certains cas (par exemple si un achat a déjà été associé à votre adresse e-mail ou à votre carte), un membre de notre équipe traite le remboursement. Conformément à la loi, nous remboursons au plus tard dans les 14 jours sur le moyen de paiement utilisé. Vous voyez le statut sur la page <strong>« Mes abonnements »</strong>.',
            ],
        ],
    ],

    'billing' => [
        'title' => 'Paiement et factures',
        'items' => [
            'billing-details' => [
                'question' => 'Pourquoi dois-je saisir des coordonnées de facturation, et où ?',
                'answer' => 'Nous émettons une facture pour chaque paiement : vous devez donc saisir vos coordonnées de facturation avant votre premier paiement. Cliquez sur votre nom, puis sur <strong>« Coordonnées de facturation »</strong>. Obligatoire : nom / raison sociale, pays, code postal, ville et adresse (ainsi que l’État pour les États-Unis). L’e-mail de facturation est facultatif : si vous le laissez vide, nous envoyons la facture à l’adresse e-mail de votre compte.',
            ],
            'currency' => [
                'question' => 'Dans quelle devise vais-je payer ?',
                'answer' => 'Selon le pays de votre adresse de facturation : en Hongrie en forints (HUF), dans les autres pays de l’Union européenne en euros (EUR), aux États-Unis en dollars (USD), en Australie en dollars australiens (AUD), et dans les autres pays en forints. Tant que vous n’avez pas saisi d’adresse de facturation, nous affichons les prix selon votre position actuelle. Si votre carte est libellée dans une autre devise, c’est votre banque qui effectue la conversion.',
            ],
            'payment-methods' => [
                'question' => 'Comment puis-je payer ?',
                'answer' => 'Le paiement s’effectue sur la page de paiement sécurisée de Stripe, par carte bancaire ou avec les autres moyens de paiement proposés dans votre pays. Vos données de carte sont traitées par Stripe : nous ne les voyons pas et ne les stockons pas.',
            ],
            'change-card' => [
                'question' => 'Comment changer ma carte bancaire ?',
                'answer' => 'Sur la page <strong>« Mes abonnements »</strong>, cliquez sur <strong>« Gérer le moyen de paiement »</strong> : sur la page sécurisée de Stripe, vous pouvez changer de carte et consulter vos factures côté Stripe. Cette option est disponible après votre premier paiement.',
            ],
            'invoices' => [
                'question' => 'Où trouver mes factures ?',
                'answer' => 'Cliquez sur votre nom, puis sur <strong>« Mes factures »</strong>. Vous y voyez vos factures et vos avoirs avec leur numéro et leur statut ; ouvrez-les avec les liens <strong>« Voir »</strong> et <strong>« Télécharger »</strong> (PDF). Nous envoyons aussi la facture par e-mail à votre adresse e-mail de facturation (ou, à défaut, à celle de votre compte).',
            ],
            'wrong-invoice-data' => [
                'question' => 'Ma facture contient des informations erronées. Que faire ?',
                'answer' => 'Corrigez vos informations sur la page <strong>« Coordonnées de facturation »</strong> : cela s’applique aux prochaines factures. Pour corriger une facture déjà émise, écrivez-nous via la page <strong>« Signaler un problème »</strong> en indiquant le numéro de facture.',
            ],
            'company-invoice' => [
                'question' => 'Puis-je obtenir une facture au nom de mon entreprise ?',
                'answer' => 'Vous pouvez indiquer le nom de l’entreprise dans le champ <strong>« Nom / raison sociale »</strong> et son adresse dans les champs d’adresse. Il n’existe pas actuellement de champ pour un numéro fiscal : si vous avez besoin d’une facture avec numéro fiscal, écrivez-nous via la page <strong>« Signaler un problème »</strong> avant de payer.',
            ],
            'payment-history' => [
                'question' => 'Où voir mes paiements ?',
                'answer' => 'Cliquez sur votre nom, puis sur <strong>« Historique des paiements »</strong>. Vous y voyez chaque événement de paiement (abonnement démarré, renouvelé, changement de formule, remboursement, etc.) avec la date, le montant et le statut ; un clic sur un élément affiche aussi les détails de la transaction.',
            ],
            'payment-processing' => [
                'question' => '« Votre paiement est en cours de traitement. » Combien de temps cela prend-il ?',
                'answer' => 'Généralement quelques secondes ; la page se met à jour d’elle-même. Si rien ne change pendant longtemps, consultez la page <strong>« Historique des paiements »</strong> ou rechargez la page. Ne lancez pas de nouveau paiement tant que le statut du précédent n’est pas clair.',
            ],
            'payment-cancelled' => [
                'question' => 'J’ai annulé le paiement. Ai-je été débité ?',
                'answer' => 'Non. Si vous annulez le paiement sur la page de paiement de Stripe, vous voyez le message « Vous avez annulé le paiement. » et nous ne débitons rien. Vous pouvez recommencer à tout moment depuis la page des formules.',
            ],
            'payment-failed' => [
                'question' => 'Le paiement ou le renouvellement a échoué. Que faire ?',
                'answer' => 'Si votre carte refuse le débit lors du renouvellement, nous vous envoyons un e-mail intitulé « Votre paiement a échoué ». Vérifiez le solde et le plafond de votre carte et que les paiements en ligne y sont autorisés, puis mettez à jour votre moyen de paiement avec le bouton <strong>« Gérer le moyen de paiement »</strong> de la page <strong>« Mes abonnements »</strong> afin que votre abonnement ne soit pas interrompu.',
            ],
            'payment-3ds' => [
                'question' => 'Ma banque demande de confirmer le paiement (3D Secure). Que faire ?',
                'answer' => 'Dans ce cas, nous vous envoyons un e-mail intitulé « Action requise pour votre paiement » : cliquez sur le bouton <strong>« Confirmer le paiement »</strong> et validez le paiement dans l’application de votre banque ou avec un code SMS. Sans confirmation, le paiement n’aboutit pas.',
            ],
            'unknown-charge' => [
                'question' => 'J’ai été débité deux fois, ou je ne reconnais pas un débit. Que faire ?',
                'answer' => 'Consultez les pages <strong>« Historique des paiements »</strong> et <strong>« Mes factures »</strong> : lors d’un passage à une formule supérieure, par exemple, un débit distinct correspondant à la différence au prorata apparaît. Les montants seulement bloqués (en attente) par la banque sont libérés d’eux-mêmes sous quelques jours. Si vous constatez toujours un problème ensuite, écrivez-nous via la page <strong>« Signaler un problème »</strong> avant de contester le débit auprès de votre banque : nous pourrons ainsi régler la situation plus rapidement.',
            ],
            'refund-arrival' => [
                'question' => 'Quand le remboursement arrivera-t-il ?',
                'answer' => 'Nous lançons le remboursement sur le moyen de paiement utilisé ; selon la banque, il apparaît généralement sur votre compte en quelques jours ouvrés. Nous émettons un avoir pour le remboursement, que vous trouverez sur la page <strong>« Mes factures »</strong>.',
            ],
        ],
    ],

    'suspension' => [
        'title' => 'Suspension et recours',
        'items' => [
            'why-suspended' => [
                'question' => 'Pourquoi mon compte a-t-il été suspendu ?',
                'answer' => 'À la suite de l’examen d’un signalement ou d’une violation des conditions d’utilisation. Le motif figure sur la page « Votre compte est suspendu » affichée après la connexion, et dans l’e-mail que nous vous avons envoyé au sujet de la suspension.',
            ],
            'what-can-i-do' => [
                'question' => 'Que puis-je faire pendant la suspension ?',
                'answer' => 'Vous ne pouvez accéder qu’à la page de recours : vous pouvez y déposer un recours, vous déconnecter et, si vous y avez droit, vous rétracter de votre abonnement.',
            ],
            'how-to-appeal' => [
                'question' => 'Comment faire un recours ?',
                'answer' => 'Connectez-vous : sur la page « Votre compte est suspendu », expliquez dans le champ <strong>« Message de recours »</strong> pourquoi vous pensez qu’il s’agit d’une erreur (2000 caractères au maximum), puis cliquez sur <strong>« Soumettre le recours »</strong>. Vous ne pouvez avoir qu’un seul recours en cours d’examen à la fois. Nous vous envoyons la décision par e-mail ; si nous l’acceptons, votre compte redevient pleinement utilisable.',
            ],
            'appeal-denied' => [
                'question' => 'Mon recours a été rejeté. Que puis-je faire ?',
                'answer' => 'Vous trouverez les raisons du rejet dans l’e-mail et sur la page de recours (« Message concernant votre précédent recours »). Si vous disposez de nouvelles informations, vous pouvez y déposer un nouveau recours.',
            ],
            'billing-during-suspension' => [
                'question' => 'Qu’advient-il de mon abonnement pendant la suspension ?',
                'answer' => 'Tant que la suspension dure, la facturation de votre abonnement est suspendue et nous ne vous débitons pas. Si votre recours est rejeté, ou si la suspension dure plus de :suspension_cancel_days jours sans recours en cours d’examen, nous annulons votre abonnement ; dans ce cas, nous ne remboursons pas la période déjà payée. Dans les :withdrawal_days jours suivant votre achat, votre droit légal de rétractation est maintenu même pendant la suspension (« Lancer la rétractation »).',
            ],
        ],
    ],

    'legal' => [
        'title' => 'Documents juridiques et confidentialité',
        'items' => [
            'where-documents' => [
                'question' => 'Où lire les conditions générales et la politique de confidentialité ?',
                'answer' => 'Via le lien <strong>« Documents juridiques »</strong> en bas de la page, dans la version actuelle qui s’applique à vous (selon votre pays ou votre région). Les informations sur l’éditeur se trouvent via le lien <strong>« Mentions légales »</strong>.',
            ],
            'accept-again' => [
                'question' => 'Pourquoi dois-je accepter de nouveau les déclarations ?',
                'answer' => 'Lorsqu’une nouvelle version de la politique de confidentialité ou des conditions générales est publiée, vous devez l’accepter pour continuer à utiliser le site. Lisez-les, puis cliquez sur <strong>« Accepter la/les déclaration(s) »</strong>. Le consentement marketing reste facultatif.',
            ],
            'acceptance-history' => [
                'question' => 'Où voir ce que j’ai accepté et quand ?',
                'answer' => 'Une fois connecté, sur la page <strong>« Documents juridiques »</strong> en bas du site, sur la carte <strong>« Mes déclarations acceptées »</strong>, ou dans la section <strong>« Déclarations juridiques »</strong> de la page <strong>« Mon compte »</strong>. Le journal indique la date, le document, la version, le pays, la langue et l’adresse IP ; le retrait du consentement marketing y figure aussi. Les mêmes informations se trouvent dans le fichier <strong>« Télécharger mes données »</strong>.',
            ],
            'withdraw-marketing' => [
                'question' => 'Comment retirer mon consentement marketing ?',
                'answer' => 'Cliquez sur votre nom, ouvrez la page <strong>« Mon compte »</strong> et, sur la carte <strong>« Consentement marketing »</strong>, cliquez sur <strong>« Retirer mon consentement »</strong>. Le retrait prend effet immédiatement, est inscrit dans le journal de vos déclarations acceptées et n’a aucune incidence sur votre compte ni sur l’utilisation du service. Au même endroit, vous pourrez de nouveau consentir avec le bouton <strong>« Je consens »</strong>. La carte n’apparaît que si une déclaration marketing est publiée pour votre pays.',
            ],
            'data-sharing' => [
                'question' => 'Transmettez-vous mes données ?',
                'answer' => 'Nous ne vendons pas vos données. Pour faire fonctionner le service, nous faisons appel à des sous-traitants sous contrat (par exemple Stripe pour les paiements par carte, un prestataire de facturation pour les factures et Amazon Web Services pour l’envoi des SMS). Google et Facebook ne nous transmettent que votre identifiant et votre adresse e-mail, et nous ne publions jamais rien en votre nom. Les détails figurent dans la politique de confidentialité.',
            ],
            'gdpr-rights' => [
                'question' => 'Comment exercer mes droits en matière de protection des données ?',
                'answer' => '<ul><li><strong>Accès, portabilité :</strong> « Télécharger mes données » sur la page Mon compte.</li><li><strong>Rectification :</strong> sur les pages Profil et Mon compte ; pour ce que vous ne pouvez pas y modifier, via la page de signalement.</li><li><strong>Effacement :</strong> « Supprimer le compte » sur la page Mon compte.</li><li><strong>Opposition, limitation, autres demandes :</strong> écrivez-nous via la page de signalement.</li></ul>Les détails figurent dans la politique de confidentialité.',
            ],
        ],
    ],

    'support' => [
        'title' => 'Signalement de problèmes et service client',
        'items' => [
            'how-to-report-issue' => [
                'question' => 'Comment signaler un bug ou un problème ?',
                'answer' => 'Cliquez sur le lien <strong>« Signaler un problème »</strong> en bas de la page et choisissez la partie du site concernée. Nous vous montrons d’abord les questions fréquentes correspondantes ; si elles ne vous ont pas aidé, vous pouvez, une fois connecté, interroger l’assistant IA (si disponible) ou remplir le formulaire : objet (facultatif) et description détaillée du problème (4000 caractères au maximum), puis <strong>« Envoyer le signalement »</strong>.',
            ],
            'report-as-guest' => [
                'question' => 'Puis-je vous écrire sans être connecté ?',
                'answer' => 'Oui, mais uniquement pour des problèmes liés à l’inscription, à l’activation du compte et à la connexion (ou « Autre »), et vous devez indiquer votre adresse e-mail pour que nous puissions vous répondre. Pour tous les autres sujets, veuillez vous connecter.',
            ],
            'ai-assistant' => [
                'question' => 'Que peut faire l’assistant IA ?',
                'answer' => 'Il apporte une aide courte et pratique sur le sujet choisi et répond dans la langue dans laquelle vous écrivez. Il ne peut pas modifier votre compte ni accorder de remboursement : dans ces cas, écrivez-nous. Après quelques (:ai_questions_before_email) questions, le bouton <strong>« Je préfère écrire un e-mail »</strong> apparaît ; la conversation est alors jointe à votre signalement, vous n’avez donc pas besoin de tout réécrire.',
            ],
            'my-tickets' => [
                'question' => 'Où voir mes signalements et les réponses ?',
                'answer' => 'Cliquez sur votre nom, puis sur <strong>« Mes remarques/réclamations »</strong>. Vous y voyez le statut de vos signalements (« Nouveau », « Répondu », « Clôturé ») et, en les ouvrant, notre réponse. Nous vous envoyons également un e-mail à propos de la réponse.',
            ],
            'response-time' => [
                'question' => 'Sous quel délai vais-je recevoir une réponse ?',
                'answer' => 'Nous nous efforçons de répondre à chaque signalement le plus rapidement possible. Dès que nous avons répondu, vous recevez un e-mail, et la réponse apparaît aussi sur la page « Mes remarques/réclamations ».',
            ],
            'report-limit' => [
                'question' => 'Pourquoi ne puis-je pas envoyer un autre signalement ?',
                'answer' => 'Pour lutter contre les abus, au maximum 5 signalements peuvent être envoyés par heure. Patientez un peu ou décrivez tous vos problèmes dans un seul signalement.',
            ],
            'report-language' => [
                'question' => 'Dans quelle langue puis-je écrire ?',
                'answer' => 'Vous pouvez écrire dans n’importe quelle langue prise en charge (hongrois, anglais, allemand, français, espagnol), et l’e-mail concernant la réponse vous est également envoyé dans votre langue.',
            ],
            'error-page' => [
                'question' => 'J’ai obtenu une page « Une erreur interne du serveur s’est produite ». Que faire ?',
                'answer' => 'Nous sommes informés automatiquement de l’erreur. Réessayez plus tard. Si vous souhaitez être prévenu lorsqu’elle sera corrigée, cliquez sur le bouton <strong>« Me notifier quand cette erreur est corrigée »</strong> de la page d’erreur. Vous pouvez suivre vos abonnements et le statut des erreurs (« Correction en cours », « Erreur corrigée ») sur la page <strong>« Mes notifications d\'erreurs »</strong>, accessible en cliquant sur votre nom.',
            ],
            'complaint' => [
                'question' => 'Comment déposer une réclamation ?',
                'answer' => 'Décrivez votre réclamation en détail sur la page <strong>« Signaler un problème »</strong> (dans la catégorie la plus appropriée) et nous vous répondrons. Vous pouvez suivre vos réclamations sur la page <strong>« Mes remarques/réclamations »</strong>. Les coordonnées de l’éditeur figurent sur la page <strong>« Mentions légales »</strong>.',
            ],
        ],
    ],
];
