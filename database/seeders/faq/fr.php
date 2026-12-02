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
                'answer' => 'Il s’agit d’une application de rencontre : sur la page <strong>Découvrir</strong>, nous vous montrons les personnes qui se trouvent près de vous (dans un rayon de :radius_km km). Lorsque deux personnes s’aiment mutuellement, un <strong>match</strong> est créé et elles peuvent alors s’envoyer des messages. Avec une personne que vous avez rencontrée en vrai, vous pouvez aussi vous connecter immédiatement grâce à un code QR.',
            ],
            'is-it-free' => [
                'question' => 'L’utilisation est-elle gratuite ?',
                'answer' => 'Oui, l’inscription et les fonctions de base sont gratuites. Avec la formule gratuite (Free), vous pouvez donner :limit_free likes par mois. Si vous avez besoin de plus, vous pouvez choisir une formule payante (Standard, Premium ou Platinum) : elles offrent un quota mensuel plus élevé ou illimité, et Platinum permet en plus de choisir sa position manuellement. Les prix dans votre devise sont visibles en cliquant sur votre nom, puis sur <strong>« Mes abonnements »</strong> et sur le bouton <strong>« Voir les formules »</strong>.',
            ],
            'minimum-age' => [
                'question' => 'Quel âge faut-il avoir pour utiliser le site ?',
                'answer' => 'Seules les personnes majeures peuvent s’inscrire. L’âge minimum est de :min_age ans par défaut, mais il est plus élevé dans certains pays ou États (par exemple 19 ou 21 ans) : nous le vérifions lors de l’inscription selon les règles du pays choisi. Si vous croisez un utilisateur qui semble mineur, signalez-le avec le motif « Utilisateur mineur » : un tel signalement restreint immédiatement le compte jusqu’à ce que nous l’ayons examiné.',
            ],
            'devices' => [
                'question' => 'Sur quels appareils et navigateurs le site fonctionne-t-il ?',
                'answer' => 'Le site fonctionne dans un navigateur, sur ordinateur, tablette et téléphone. Nous recommandons une version récente d’un navigateur moderne (Chrome, Firefox, Safari, Edge) avec JavaScript et les cookies activés. Le partage de position et les notifications push nécessitent aussi l’autorisation de votre navigateur, qui vous la demande lors de la première activation.',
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
            'required-data' => [
                'question' => 'Quelles informations dois-je fournir ?',
                'answer' => 'Pour l’inscription : nom, date de naissance, adresse e-mail, mot de passe (en cas d’inscription par e-mail) et pays. Ensuite, lorsque vous complétez votre profil, votre genre est obligatoire, tandis que le réglage « Vous recherchez ? » et la photo de profil sont facultatifs. Les autres utilisateurs ne voient que votre nom et votre photo de profil.',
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
            'after-registration' => [
                'question' => 'Que dois-je faire après l’inscription ?',
                'answer' => '<ol><li>Confirmez votre adresse e-mail avec le lien contenu dans l’e-mail envoyé (valable :verify_link_minutes minutes).</li><li>Complétez votre profil : l’indication de votre genre est obligatoire, sans elle les autres pages ne sont pas accessibles.</li><li>Activez le partage de position pour voir les personnes près de vous sur la page <strong>Découvrir</strong> et pour qu’elles vous voient aussi.</li></ol>',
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
            'complete-profile-first' => [
                'question' => 'Pourquoi suis-je toujours redirigé vers la page Profil ?',
                'answer' => 'Avant d’utiliser le site, vous devez compléter votre profil : indiquez au moins votre genre et enregistrez avec le bouton <strong>« Enregistrer »</strong>. Tant que ce n’est pas fait, toutes les autres pages vous renvoient ici.',
            ],
            'what-others-see' => [
                'question' => 'Que voient les autres de moi ?',
                'answer' => 'Dans Découvrir, parmi les Matchs et dans les Messages : votre nom et votre photo de profil (ou votre avatar illustré). Vos matchs voient en plus si vous êtes en ligne en ce moment. Personne ne voit votre adresse e-mail, votre numéro de téléphone, votre date de naissance, votre genre ni votre position exacte.',
            ],
            'change-nickname' => [
                'question' => 'Comment changer mon nom ?',
                'answer' => 'Cliquez sur votre nom, puis sur <strong>« Mon profil »</strong>, modifiez le champ <strong>« Nom »</strong> et cliquez sur <strong>« Enregistrer »</strong>. Vous pouvez le changer à tout moment ; vos matchs verront le nouveau nom.',
            ],
            'upload-photo' => [
                'question' => 'Comment télécharger une photo de profil ?',
                'answer' => 'Dans la section <strong>« Photo de profil »</strong> de la page <strong>« Mon profil »</strong>, glissez une image ou cliquez pour la sélectionner. Réglez le recadrage rond avec le curseur <strong>« Zoom »</strong> et en déplaçant l’image, puis cliquez sur <strong>« Enregistrer »</strong>. Formats acceptés : JPG, PNG, GIF, BMP, WEBP et AVIF, jusqu’à 8 Mo et 2048 × 2048 pixels.',
            ],
            'photo-upload-failed' => [
                'question' => '« Impossible de charger l’image. » Quel peut être le problème ?',
                'answer' => '<ul><li>L’image est trop grande : au maximum 8 Mo et 2048 × 2048 pixels. Réduisez-la ou faites-en une capture d’écran.</li><li>Le format n’est pas pris en charge (par exemple les photos HEIC de l’iPhone) : enregistrez-la en JPG.</li><li>Vous avez téléchargé trop d’images en peu de temps : patientez quelques minutes.</li></ul>',
            ],
            'illustrated-avatar' => [
                'question' => 'Puis-je choisir un avatar illustré au lieu d’une photo ?',
                'answer' => 'Oui. Sur la page <strong>« Mon profil »</strong>, dans la section <strong>« ...ou choisissez un avatar illustré »</strong>, vous pouvez choisir parmi les groupes « Classiques » et « Coquins » des onglets « Hommes » et « Femmes » : un clic suffit.',
            ],
            'remove-photo' => [
                'question' => 'Puis-je supprimer ma photo de profil ?',
                'answer' => 'Oui. Sur la page <strong>« Mon profil »</strong>, cliquez sur <strong>« Supprimer la photo de profil »</strong> sous votre photo et confirmez. Nous supprimons aussi l’image téléchargée de notre stockage, et la première lettre de votre nom s’affiche à la place. Si vous voulez seulement la changer, téléchargez une nouvelle image ou choisissez un avatar illustré : l’ancienne photo est alors supprimée elle aussi.',
            ],
            'photo-rules' => [
                'question' => 'Quel type de photo puis-je télécharger ?',
                'answer' => 'Uniquement une photo convenable de vous-même. Les images montrant de la nudité, de la violence ou un contenu choquant, ainsi que les photos d’autres personnes, sont interdites. Les utilisateurs peuvent signaler de tels profils, et une infraction aux règles peut entraîner la suspension du compte.',
            ],
            'change-gender' => [
                'question' => 'Puis-je changer mon genre dans mon profil ?',
                'answer' => 'Le genre ne peut être indiqué qu’une seule fois, lors de la première complétion du profil ; il ne peut plus être modifié ensuite sur le site. Si vous l’avez mal indiqué, écrivez-nous via la page <strong>« Signaler un problème »</strong>, catégorie « Profil ».',
            ],
            'looking-for' => [
                'question' => 'À quoi sert le réglage « Vous recherchez ? » ?',
                'answer' => 'Vous y choisissez qui vous souhaitez voir : « Des hommes », « Des femmes » ou « Tout le monde ». Le filtrage est réciproque : nous ne montrons que les personnes dont le genre correspond à votre réglage et dont le réglage accepte aussi votre genre. Avec « Non défini », nous ne filtrons pas de votre côté. Vous pouvez le modifier à tout moment ; Découvrir utilise le nouveau réglage au prochain chargement.',
            ],
            'change-birthdate' => [
                'question' => 'Puis-je modifier ma date de naissance ?',
                'answer' => 'Non, la date de naissance ne peut pas être modifiée après l’inscription. Si vous vous êtes trompé, écrivez-nous via la page <strong>« Signaler un problème »</strong>, catégorie « Profil ».',
            ],
            'profile-not-saved' => [
                'question' => 'Mon profil ne s’enregistre pas. Quel est le problème ?',
                'answer' => 'Consultez les messages d’erreur sous les champs : le nom est obligatoire, ainsi que le genre lors de la première saisie. Si la page est restée ouverte longtemps, votre session a peut-être expiré : rechargez la page et enregistrez à nouveau.',
            ],
        ],
    ],

    'location' => [
        'title' => 'Partage de position',
        'items' => [
            'why-share' => [
                'question' => 'Pourquoi dois-je partager ma position ?',
                'answer' => '<strong>Découvrir</strong> affiche les personnes dans un rayon de :radius_km km autour de votre position enregistrée. Sans position enregistrée, Découvrir reste vide (« Partagez votre position pour voir les personnes à proximité. ») et vous n’apparaissez pas non plus chez les autres. Vos matchs et messages existants ne nécessitent pas le partage de position.',
            ],
            'how-to-enable' => [
                'question' => 'Comment activer le partage de position ?',
                'answer' => 'Cliquez sur votre nom, ouvrez <strong>« Notifications et partage de position »</strong> et activez l’interrupteur <strong>« Partager la position »</strong>, ou cliquez sur le bouton <strong>« Partager la position »</strong> de la page Découvrir. Votre navigateur vous demande alors l’autorisation : choisissez « Autoriser ».',
            ],
            'who-sees-location' => [
                'question' => 'Qui voit ma position exacte ?',
                'answer' => 'Personne. Nous utilisons votre position uniquement sur notre serveur pour calculer qui se trouve dans votre rayon. Les autres ne voient ni votre position ni la distance qui les sépare de vous.',
            ],
            'update-frequency' => [
                'question' => 'À quelle fréquence ma position est-elle mise à jour ?',
                'answer' => 'Tant que le site est ouvert dans votre navigateur et que le partage est activé, nous la vérifions environ toutes les :location_interval_minutes minutes et ne l’enregistrons que si vous vous êtes déplacé d’au moins 1 km (si vous restez au même endroit, nous actualisons sa date une fois par jour). Lorsque le site est fermé, nous ne suivons pas votre position.',
            ],
            'per-device' => [
                'question' => 'Dois-je l’activer séparément sur chaque appareil ?',
                'answer' => 'Oui, le réglage du partage de position est enregistré par navigateur : vous devez donc l’activer et l’autoriser séparément sur chaque appareil (et navigateur).',
            ],
            'browser-blocked' => [
                'question' => 'Il est indiqué que l’accès à la position est bloqué dans mon navigateur. Que faire ?',
                'answer' => 'Vous avez refusé l’autorisation auparavant. Cliquez sur l’icône du cadenas (ou des paramètres) à côté de la barre d’adresse, autorisez l’accès à la position dans les paramètres du site, puis rechargez la page. Sur un téléphone, vérifiez aussi que la localisation de l’appareil est activée et que le navigateur peut l’utiliser.',
            ],
            'browser-unsupported' => [
                'question' => '« Votre navigateur ne prend pas en charge le partage de position. » Que faire ?',
                'answer' => 'Utilisez un navigateur moderne à jour (Chrome, Firefox, Safari, Edge). La géolocalisation ne fonctionne que sur une connexion sécurisée (https://).',
            ],
            'turn-off' => [
                'question' => 'Que se passe-t-il si je désactive le partage de position ?',
                'answer' => 'Nous supprimons immédiatement votre position enregistrée (y compris une position Platinum définie manuellement) : vous disparaissez de Découvrir chez les autres, et votre propre Découvrir devient vide. Vos matchs et conversations existants sont conservés. L’autorisation de localisation du navigateur reste active ; si vous souhaitez aussi la retirer, utilisez l’icône du cadenas à côté de la barre d’adresse.',
            ],
            'not-visible-after-break' => [
                'question' => 'Je n’ai pas utilisé le site depuis longtemps. Pourquoi les autres ne me voient-ils pas ?',
                'answer' => 'Les personnes dont la position a été mise à jour pour la dernière fois il y a plus de :location_max_age_days jours n’apparaissent plus dans Découvrir. Ouvrez le site avec le partage de position activé : vous réapparaîtrez dès la prochaine mise à jour.',
            ],
            'inaccurate-location' => [
                'question' => 'Ma position est imprécise. Pourquoi ?',
                'answer' => 'C’est votre navigateur qui détermine votre position (par GPS, Wi-Fi ou réseau). Sur ordinateur, l’erreur peut atteindre plusieurs kilomètres. L’utilisation d’un VPN peut la fausser. Sur téléphone, activez la localisation précise et autorisez-la pour le navigateur.',
            ],
            'manual-location' => [
                'question' => 'Puis-je indiquer ma position manuellement (par exemple avant un voyage) ?',
                'answer' => 'Oui, avec la formule Platinum : dans la section <strong>« Changer de position »</strong> de la page <strong>« Notifications et partage de position »</strong>, choisissez un pays, recherchez la ville, sélectionnez-la et cliquez sur <strong>« Définir la position »</strong>. Dès lors, Découvrir et les matchs utilisent le rayon de :radius_km km autour de la ville choisie, et les autres vous y voient aussi. Vous pouvez revenir à tout moment avec le bouton <strong>« Revenir à ma position réelle »</strong>. Avec les autres formules, c’est le bouton <strong>« Voir les formules »</strong> qui s’affiche.',
            ],
            'manual-location-after-platinum' => [
                'question' => 'Qu’advient-il de ma position définie manuellement à la fin de ma formule Platinum ?',
                'answer' => 'À la prochaine mise à jour de position, votre position réelle s’applique de nouveau automatiquement. Le bouton <strong>« Revenir à ma position réelle »</strong> est toujours disponible, quelle que soit votre formule.',
            ],
            'city-not-listed' => [
                'question' => 'Je ne trouve pas ma ville dans la liste de position manuelle.',
                'answer' => 'La liste ne contient que les grandes villes. Choisissez la grande ville la plus proche de chez vous : Découvrir cherche de toute façon dans un rayon de :radius_km km.',
            ],
        ],
    ],

    'discover' => [
        'title' => 'Découvrir',
        'items' => [
            'how-it-works' => [
                'question' => 'Comment fonctionne Découvrir ?',
                'answer' => 'Sur la page <strong>Découvrir</strong>, vous voyez les cartes des personnes près de vous (nom et photo de profil). Si vous cliquez sur une carte (cœur), vous aimez cette personne et la carte disparaît. Si elle vous a déjà aimé, un match est créé immédiatement (« Nouveau match ! ») ; sinon, vous voyez le message « Liké ! », et le match sera créé lorsqu’elle vous aimera à son tour.',
            ],
            'who-appears' => [
                'question' => 'Qui apparaît dans Découvrir ?',
                'answer' => 'Les personnes qui :<ul><li>se trouvent à moins de :radius_km km de votre position enregistrée et dont la position a été mise à jour au cours des :location_max_age_days derniers jours,</li><li>ont complété leur profil,</li><li>correspondent mutuellement au réglage « Vous recherchez ? » de l’autre,</li><li>ne sont pas suspendues.</li></ul>N’apparaissent pas les personnes avec qui vous avez déjà un match ou que vous avez déjà aimées, ni celles dont l’un de vous a bloqué l’autre. L’ordre est aléatoire et nous chargeons au maximum :discover_max_candidates profils à la fois.',
            ],
            'empty-list' => [
                'question' => '« Plus aucun profil à découvrir. » Pourquoi la liste est-elle vide ?',
                'answer' => 'Vous avez probablement déjà aimé toutes les personnes de votre secteur qui remplissent les conditions, ou il y a simplement peu d’utilisateurs près de vous en ce moment. Vérifiez votre réglage « Vous recherchez ? » et revenez plus tard (de nouveaux utilisateurs arrivent en permanence) ; avec la formule Platinum, vous pouvez aussi chercher depuis une autre ville.',
            ],
            'location-required' => [
                'question' => '« Partagez votre position pour voir les personnes à proximité. » Que faire ?',
                'answer' => 'Vous n’avez pas de position enregistrée. Cliquez sur le bouton <strong>« Partager la position »</strong> en dessous et autorisez l’accès à la position dans votre navigateur. Si vous obtenez un message d’erreur, consultez la section « Partage de position ».',
            ],
            'undo-like' => [
                'question' => 'Puis-je retirer un like ?',
                'answer' => 'Non, un like ne peut pas être retiré. Si l’autre personne ne le rend pas, il expire après :like_ttl_days jours, après quoi vous pouvez de nouveau vous voir. Si un match a déjà été créé, vous pouvez l’annuler ou bloquer la personne sur la page Matchs.',
            ],
            'skip-profile' => [
                'question' => 'Comment passer quelqu’un qui ne m’intéresse pas ?',
                'answer' => 'Ne cliquez simplement pas dessus. Il n’y a pas de bouton « Je n’aime pas », et l’autre personne n’en saura rien. Lorsque vous rechargez la page, vous obtenez des candidats dans un ordre aléatoire.',
            ],
            'who-liked-me' => [
                'question' => 'Puis-je savoir qui m’a aimé ?',
                'answer' => 'Non. Les likes sont confidentiels : vous ne l’apprenez que lorsque c’est réciproque, c’est-à-dire quand un match est créé.',
            ],
            'like-notification' => [
                'question' => 'L’autre personne est-elle prévenue quand je l’aime ?',
                'answer' => 'Non, elle ne reçoit aucune notification pour le like. Nous ne prévenons que lors de la création d’un match : la personne qui a aimé en premier reçoit une notification (à l’icône de cloche, et en notification push si elle l’a activée), et celle qui a créé le match voit immédiatement le message « Nouveau match ! ».',
            ],
            'monthly-limit' => [
                'question' => '« Vous avez atteint votre limite mensuelle de matchs. » Qu’est-ce que cela signifie ?',
                'answer' => 'Le quota mensuel compte les likes que vous donnez : chaque nouveau like utilise une unité, même s’il n’aboutit pas à un match (accepter une invitation QR compte aussi pour une unité). Quota par formule : Free :limit_free, Standard :limit_standard, Premium :limit_premium, Platinum illimité. Le compteur est remis à zéro au début de chaque mois civil ; en passant à une formule supérieure, le nouveau quota s’applique immédiatement.',
            ],
            'cannot-match' => [
                'question' => '« Un match ne peut pas être créé avec cet utilisateur. » Pourquoi ?',
                'answer' => 'Entre-temps, la personne a peut-être quitté votre secteur, modifié son réglage, l’un de vous a bloqué l’autre, ou son compte fait l’objet d’une restriction. Pour des raisons de confidentialité, nous ne précisons pas la raison exacte. Rechargez la page pour obtenir une liste à jour.',
            ],
            'same-person-again' => [
                'question' => 'Pourquoi revois-je quelqu’un que j’ai déjà aimé ou avec qui j’ai eu un match ?',
                'answer' => 'Il y a deux raisons possibles : votre like non réciproque a expiré après :like_ttl_days jours, ou l’un de vous a annulé le match ; dans ce cas, vous pouvez réapparaître dans le Découvrir de l’autre.',
            ],
            'filters' => [
                'question' => 'Puis-je filtrer par âge ou par distance ?',
                'answer' => 'Pas pour le moment. Le rayon est de :radius_km km pour tout le monde, et le filtrage par genre se règle avec « Vous recherchez ? » sur la page Profil.',
            ],
            'new-candidates' => [
                'question' => 'Comment obtenir de nouveaux candidats ?',
                'answer' => 'Rechargez la page Découvrir : à chaque chargement, vous obtenez une nouvelle liste aléatoire des utilisateurs de votre secteur que vous n’avez pas encore aimés.',
            ],
        ],
    ],

    'matches' => [
        'title' => 'Matchs',
        'items' => [
            'what-is-match' => [
                'question' => 'Qu’est-ce qu’un match ?',
                'answer' => 'Un match est créé lorsque deux utilisateurs s’aiment mutuellement dans Découvrir, ou lorsque quelqu’un accepte l’invitation QR de l’autre. Vous pouvez ensuite vous envoyer des messages.',
            ],
            'where-are-matches' => [
                'question' => 'Où voir mes matchs ?',
                'answer' => 'Dans le menu <strong>« Matchs »</strong> : les nouveaux sont signalés par l’étiquette « Nouveau ». Sur la page <strong>« Messages »</strong>, la barre du haut affiche les matchs avec qui vous n’avez pas encore discuté, et la liste de gauche vos conversations en cours.',
            ],
            'new-match-notification' => [
                'question' => 'Comment savoir que j’ai un nouveau match ?',
                'answer' => 'Si vous avez aimé en premier, vous recevez une notification à l’icône de cloche (et une notification push si vous l’avez activée). Si c’est votre like qui a créé le match, le message « Nouveau match ! » s’affiche immédiatement. Sur la page Matchs, les nouveaux matchs portent l’étiquette « Nouveau ».',
            ],
            'unmatch' => [
                'question' => 'Comment mettre fin à un match ?',
                'answer' => 'Sur la page <strong>« Matchs »</strong>, ouvrez le menu de la carte, choisissez <strong>« Annuler le match »</strong> et confirmez. Le match et toute votre conversation sont supprimés pour vous deux, et vous ne pouvez plus vous écrire. Vous pourrez vous recroiser plus tard dans Découvrir ; si vous ne le souhaitez pas non plus, choisissez <strong>« Bloquer »</strong>.',
            ],
            'unmatch-vs-block' => [
                'question' => 'Quelle est la différence entre annuler un match et bloquer ?',
                'answer' => '<ul><li><strong>Annuler le match :</strong> le match prend fin et la conversation est supprimée, mais vous pourrez vous aimer à nouveau plus tard.</li><li><strong>Bloquer :</strong> la même chose et, en plus, vous n’apparaissez plus dans le Découvrir de l’autre et ne pouvez plus avoir de match ni vous écrire, dans les deux sens.</li></ul>Dans aucun des deux cas nous n’envoyons de notification particulière à l’autre personne.',
            ],
            'match-disappeared' => [
                'question' => 'Un de mes matchs a disparu. Que s’est-il passé ?',
                'answer' => 'L’autre personne a annulé le match ou vous a bloqué, a supprimé son compte, ou son compte a été suspendu. Pour des raisons de confidentialité, nous ne précisons pas ce qui s’est passé. La conversation ne peut pas être restaurée dans ce cas.',
            ],
            'match-limit' => [
                'question' => 'Le nombre de matchs est-il limité ?',
                'answer' => 'Le nombre de matchs n’est pas limité ; le quota mensuel s’applique aux likes donnés (et à l’acceptation d’invitations QR). Les pages Matchs et Messages affichent vos :max_listed_matches matchs les plus récents selon la dernière activité.',
            ],
            'rematch' => [
                'question' => 'Pouvons-nous avoir un nouveau match après une annulation ?',
                'answer' => 'Oui, si vous vous aimez de nouveau tous les deux dans Découvrir (et êtes dans le secteur l’un de l’autre). L’ancienne conversation ne revient pas pour autant. Après un blocage, ce n’est pas possible.',
            ],
        ],
    ],

    'chat' => [
        'title' => 'Messages',
        'items' => [
            'who-can-message' => [
                'question' => 'À qui puis-je envoyer des messages ?',
                'answer' => 'Uniquement à vos matchs. S’il n’y a pas de match entre vous (ou si l’un de vous a bloqué l’autre), vous ne pouvez pas vous envoyer de messages.',
            ],
            'start-conversation' => [
                'question' => 'Comment commencer une conversation ?',
                'answer' => 'Ouvrez la page <strong>« Messages »</strong> et, dans la barre du haut, cliquez sur le match avec qui vous n’avez pas encore discuté. Saisissez votre message (« Écrivez un message... ») et cliquez sur <strong>« Envoyer »</strong> ou appuyez sur Entrée.',
            ],
            'messages-disappeared' => [
                'question' => 'Pourquoi mes messages ont-ils disparu ?',
                'answer' => 'Pour protéger votre vie privée, les messages sont supprimés automatiquement :chat_ttl_minutes minutes après leur envoi ; la liste des conversations affiche alors « Les messages ont expiré ». Une conversation est également supprimée si l’un de vous annule le match ou bloque l’autre. Les messages supprimés ne peuvent pas être restaurés.',
            ],
            'save-messages' => [
                'question' => 'Puis-je enregistrer une conversation ?',
                'answer' => 'Il n’existe pas de fonction d’enregistrement. <strong>« Télécharger mes données »</strong> (page Mon compte) contient les messages qui existent encore au moment du téléchargement, mais les messages sont de toute façon supprimés après :chat_ttl_minutes minutes.',
            ],
            'message-length' => [
                'question' => 'Quelle peut être la longueur d’un message, et puis-je envoyer des photos ?',
                'answer' => 'Un message peut contenir au maximum 2000 caractères. Le bouton emoji vous permet d’insérer des émojis. Il n’est pas possible pour le moment d’envoyer des photos, des fichiers ou des messages vocaux.',
            ],
            'cannot-send' => [
                'question' => '« Échec de l’envoi du message. » Que faire ?',
                'answer' => 'Vérifiez votre connexion internet et rechargez la page. Si l’erreur indique que vous n’êtes pas matchés ou que l’un de vous a bloqué l’autre, le match a pris fin entre-temps : plus aucun message ne peut alors être envoyé.',
            ],
            'read-receipts' => [
                'question' => 'L’autre personne voit-elle que j’ai lu son message ?',
                'answer' => 'Non, nous n’affichons pas d’accusés de lecture. Vous seul voyez le nombre de vos messages non lus ; lorsque vous ouvrez une conversation, ses messages sont marqués comme lus.',
            ],
            'unread-badge' => [
                'question' => 'Que signifie le nombre à côté du menu Messages ?',
                'answer' => 'Le nombre de vos messages non lus. Lorsque vous ouvrez la conversation concernée, ce nombre diminue.',
            ],
            'online-status' => [
                'question' => 'Que signifient « En ligne » et « Hors ligne » ?',
                'answer' => '« En ligne » signifie que votre match a actuellement le site ouvert dans un navigateur (sur n’importe quelle page) ; quelques minutes après la fermeture, l’indication passe à « Hors ligne ». Seuls vos matchs voient votre statut, et il ne peut pas être masqué. Si aucune des deux indications ne s’affiche pour un match, son statut est inconnu, par exemple parce qu’il utilise l’application dans une autre région géographique (p. ex. hors d’Europe) ou parce que le service en temps réel est momentanément indisponible.',
            ],
            'realtime-unavailable' => [
                'question' => '« Le service en temps réel est actuellement indisponible. » Qu’est-ce que cela signifie ?',
                'answer' => 'La remise instantanée des messages est temporairement indisponible. Les messages peuvent toujours être envoyés et arrivent bien, mais la liste ne se met pas à jour instantanément, seulement environ toutes les 20 secondes, et le statut en ligne n’est pas affiché. Cela se rétablit généralement tout seul : rechargez la page plus tard.',
            ],
            'new-message-notification' => [
                'question' => 'Suis-je averti des nouveaux messages quand je ne suis pas sur le site ?',
                'answer' => 'Oui, si vous avez activé les notifications push (sur la page <strong>« Notifications et partage de position »</strong>, ou avec le bouton <strong>« Activer les notifications »</strong> de la page Messages). Pour une même conversation, nous envoyons au maximum une notification toutes les :push_coalesce_seconds secondes afin de ne pas vous submerger. Les nouveaux messages n’apparaissent pas à l’icône de cloche, mais sous forme de nombre à côté du menu Messages.',
            ],
            'older-messages' => [
                'question' => 'Comment voir les messages précédents d’une conversation ?',
                'answer' => 'Faites défiler la conversation vers le haut : les messages précédents se chargent automatiquement. Seuls les messages pas encore expirés (datant de moins de :chat_ttl_minutes minutes) sont disponibles.',
            ],
            'report-from-chat' => [
                'question' => 'Comment signaler ou bloquer quelqu’un depuis une conversation ?',
                'answer' => 'Ouvrez le menu de la conversation dans son en-tête et choisissez <strong>« Signaler »</strong> ou <strong>« Bloquer »</strong>. Les détails figurent dans la section « Sécurité : blocage et signalement ».',
            ],
        ],
    ],

    'notifications' => [
        'title' => 'Notifications',
        'items' => [
            'bell' => [
                'question' => 'Que montre l’icône de cloche ?',
                'answer' => 'Vos notifications non lues : nouveaux matchs et messages de notre équipe. Cliquer sur une notification ouvre la page correspondante, et le bouton <strong>« Tout marquer comme lu »</strong> les marque toutes comme lues d’un coup. Les nouveaux messages de chat n’apparaissent pas ici, mais sous forme de nombre à côté du menu Messages.',
            ],
            'read-notifications' => [
                'question' => 'Où trouver les notifications déjà lues ?',
                'answer' => 'Nous ne conservons pas les notifications lues : dès que vous ouvrez une notification (ou cliquez sur <strong>« Tout marquer comme lu »</strong>), elle est supprimée. Les notifications non lues sont supprimées automatiquement au bout de :notification_ttl_days jours. Vous retrouverez toujours vos nouveaux matchs sur la page <strong>« Matchs »</strong>.',
            ],
            'enable-push' => [
                'question' => 'Comment activer les notifications push ?',
                'answer' => 'Cliquez sur votre nom, ouvrez <strong>« Notifications et partage de position »</strong> et activez l’interrupteur <strong>« Notifications push »</strong> ; votre navigateur demande l’autorisation : choisissez « Autoriser ». Le bouton <strong>« Activer les notifications »</strong> de la page Messages fait la même chose. Le réglage s’applique par navigateur : vous devez l’activer séparément sur chaque appareil.',
            ],
            'push-content' => [
                'question' => 'Pour quoi vais-je recevoir des notifications push ?',
                'answer' => 'Pour les nouveaux messages (au maximum une toutes les :push_coalesce_seconds secondes par conversation), les nouveaux matchs et les messages de notre équipe, lorsque le site n’est pas ouvert. S’il est ouvert, vous voyez les nouveautés directement sur le site et nous n’envoyons pas de notification push.',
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
                'answer' => 'Avec l’interrupteur <strong>« Notifications push »</strong> de la page <strong>« Notifications et partage de position »</strong> : nous n’envoyons ensuite plus de notifications push à cet appareil. L’autorisation du navigateur reste active ; si vous souhaitez aussi la retirer, utilisez l’icône du cadenas à côté de la barre d’adresse. Si vous bloquez les notifications dans le navigateur, l’interrupteur suit automatiquement.',
            ],
            'emails' => [
                'question' => 'Quels e-mails envoyez-vous ?',
                'answer' => 'Uniquement des e-mails liés à votre compte : confirmation de l’e-mail, lien de connexion, réinitialisation du mot de passe, changement d’adresse e-mail, codes de confirmation, problèmes de paiement et confirmation de paiement, factures, confirmation de rétractation, réponses à vos signalements, résultat de vos signalements, suspension et décisions sur les recours. Ils ne peuvent pas être désactivés. Nous ne pouvons vous envoyer d’e-mails publicitaires qu’avec votre consentement marketing distinct. Vous pouvez retirer votre consentement marketing à tout moment sur la page <strong>« Mon compte »</strong>.',
            ],
        ],
    ],

    'qr' => [
        'title' => 'Invitation par code QR',
        'items' => [
            'what-is-qr' => [
                'question' => 'À quoi sert l’invitation par code QR ?',
                'answer' => 'Si vous rencontrez quelqu’un en personne, vous pouvez lui montrer votre code QR : s’il le scanne et l’accepte, vous obtenez immédiatement un match, sans passer par Découvrir et sans tenir compte de la distance ni du réglage « Vous recherchez ? ».',
            ],
            'generate-qr' => [
                'question' => 'Comment créer un code QR ?',
                'answer' => 'Cliquez sur votre nom, puis sur <strong>« Inviter avec un code QR »</strong>. Vous y voyez combien de codes vous pouvez encore créer aujourd’hui et ce mois-ci ; cliquez sur <strong>« Oui, donnez-moi le code QR »</strong> et le code s’affiche. L’autre personne le scanne avec l’appareil photo de son téléphone.',
            ],
            'accept-qr' => [
                'question' => 'Comment accepter une invitation QR ?',
                'answer' => 'Scannez le code avec l’appareil photo de votre téléphone et ouvrez le lien. Si vous n’êtes pas connecté, connectez-vous ou inscrivez-vous d’abord : nous vous ramènerons ensuite à l’invitation. Cliquez sur <strong>« Accepter »</strong> : le match est créé et vous arrivez sur la page Matchs.',
            ],
            'qr-validity' => [
                'question' => 'Combien de temps un code QR est-il valable ?',
                'answer' => '60 minutes, et il ne peut être accepté qu’une seule fois. Vous pouvez en créer un nouveau avec le bouton <strong>« Générer un nouveau code QR »</strong> ; cela consomme aussi une unité de votre quota.',
            ],
            'qr-limits' => [
                'question' => 'Combien de codes QR puis-je créer ?',
                'answer' => 'Par formule :<ul><li>Free : :qr_daily_free par jour, :qr_monthly_free par mois,</li><li>Standard : :qr_daily_standard par jour, :qr_monthly_standard par mois,</li><li>Premium : :qr_daily_premium par jour, :qr_monthly_premium par mois,</li><li>Platinum : :qr_daily_platinum par jour, illimité par mois.</li></ul>Chaque code créé (y compris les codes régénérés) est compté. Le quota quotidien est remis à zéro à minuit, le quota mensuel le premier jour du mois.',
            ],
            'qr-invalid' => [
                'question' => '« Le code QR est invalide, ou a déjà expiré/été utilisé. » Que faire ?',
                'answer' => 'Le code a expiré (après 60 minutes), quelqu’un l’a déjà accepté, ou la personne qui invite en a généré un nouveau. Demandez-lui de créer un nouveau code.',
            ],
            'own-qr' => [
                'question' => '« C’est votre propre code QR. » Qu’est-ce que cela signifie ?',
                'answer' => 'Vous avez scanné votre propre invitation : vous devez la montrer à la personne avec qui vous souhaitez vous connecter. On ne peut pas accepter sa propre invitation.',
            ],
            'qr-counts-to-limit' => [
                'question' => 'Accepter une invitation QR compte-t-il dans mon quota mensuel ?',
                'answer' => 'Oui, cela consomme une unité du quota mensuel de la personne qui accepte (le même que celui des likes). Si votre quota est épuisé, vous ne pourrez accepter l’invitation qu’après sa remise à zéro le mois suivant ou en passant à une formule supérieure.',
            ],
            'already-connected' => [
                'question' => '« Vous êtes déjà connecté avec cet utilisateur. » Qu’est-ce que cela signifie ?',
                'answer' => 'Vous avez déjà un match, il n’y a donc rien à accepter : retrouvez la personne sur la page Matchs ou Messages.',
            ],
            'cannot-connect' => [
                'question' => '« Une connexion ne peut pas être créée avec cet utilisateur. » Pourquoi ?',
                'answer' => 'L’un de vous a bloqué l’autre, ou l’un des comptes fait l’objet d’une restriction. Pour des raisons de confidentialité, nous ne précisons pas la raison exacte.',
            ],
        ],
    ],

    'safety' => [
        'title' => 'Sécurité : blocage et signalement',
        'items' => [
            'how-to-block' => [
                'question' => 'Comment bloquer quelqu’un ?',
                'answer' => 'Sur la page <strong>« Matchs »</strong>, dans le menu de la carte, ou dans le menu d’une conversation, choisissez <strong>« Bloquer »</strong> et confirmez.',
            ],
            'block-effects' => [
                'question' => 'Que se passe-t-il quand je bloque quelqu’un ?',
                'answer' => 'Votre match prend fin, votre conversation est supprimée, et vous ne pouvez plus vous écrire, ni apparaître dans le Découvrir de l’autre, ni avoir de nouveau match, dans les deux sens. La personne ne voit plus non plus votre statut en ligne. Elle ne reçoit aucune notification particulière concernant le blocage. Vous pourrez lever le blocage plus tard dans la section <strong>« Utilisateurs bloqués »</strong> de la page <strong>« Mon compte »</strong>.',
            ],
            'unblock' => [
                'question' => 'Puis-je annuler un blocage ?',
                'answer' => 'Oui. Cliquez sur votre nom, ouvrez la page <strong>« Mon compte »</strong> et, sur la carte <strong>« Utilisateurs bloqués »</strong>, cliquez sur <strong>« Gérer les utilisateurs bloqués »</strong>. Dans la liste, utilisez le bouton <strong>« Débloquer »</strong> à côté de la personne. Vous pourrez ensuite réapparaître dans le Découvrir de l’autre, mais l’ancien match et la conversation ne sont pas restaurés.',
            ],
            'how-to-report' => [
                'question' => 'Comment signaler quelqu’un ?',
                'answer' => 'Sur la page <strong>« Matchs »</strong>, avec l’option <strong>« Signaler »</strong> du menu de la carte, ou avec <strong>« Signaler »</strong> dans le menu d’une conversation. Choisissez le motif (spam, harcèlement, faux profil, contenu inapproprié, utilisateur mineur, autre), décrivez brièvement ce qui s’est passé si vous le souhaitez (2000 caractères au maximum), puis cliquez sur <strong>« Envoyer le signalement »</strong>.',
            ],
            'who-can-be-reported' => [
                'question' => 'Qui puis-je signaler ?',
                'answer' => 'Une personne avec qui vous avez un match, ou qui peut vous apparaître comme utilisateur de votre secteur. Dans les autres cas, vous obtenez le message « Vous ne pouvez signaler qu’une personne avec qui vous avez un match ou qui se trouve près de chez vous. »',
            ],
            'after-report' => [
                'question' => 'Que se passe-t-il après mon signalement ?',
                'answer' => 'Nos modérateurs l’examinent. Pour qu’il y ait des preuves même si les messages sont supprimés automatiquement entre-temps, nous enregistrons lors du signalement les derniers messages échangés entre vous (au maximum :evidence_limit) pour l’examen. Vous recevrez un e-mail sur le résultat : soit nous avons pris des mesures contre la personne, soit nous n’avons constaté aucune infraction.',
            ],
            'is-report-anonymous' => [
                'question' => 'La personne signalée saura-t-elle que c’est moi qui l’ai signalée ?',
                'answer' => 'Non. Nous ne révélons pas l’identité de l’auteur du signalement ; en cas de suspension, la personne concernée ne voit que la catégorie du motif du signalement.',
            ],
            'block-after-report' => [
                'question' => 'Le signalement bloque-t-il aussi la personne ?',
                'answer' => 'Non, le signalement ne bloque pas automatiquement. Si vous ne souhaitez plus être en contact, bloquez-la aussi séparément.',
            ],
            'when-reported' => [
                'question' => 'Que se passe-t-il si quelqu’un me signale ?',
                'answer' => 'Nos modérateurs examinent le signalement. Si au moins :auto_restrict_reporters utilisateurs différents vous signalent en :auto_restrict_days jours, ou si quelqu’un vous signale comme mineur, votre compte est automatiquement restreint pendant l’examen : vous ne pouvez plus donner de nouveaux likes et aucun nouveau match ne peut être créé, mais vos conversations existantes continuent de fonctionner. Si le signalement est infondé, la restriction est levée ; en cas d’infraction, nous pouvons suspendre votre compte, ce dont vous serez informé par e-mail.',
            ],
            'safety-tips' => [
                'question' => 'Quels conseils de sécurité suivre ?',
                'answer' => '<ul><li>Ne communiquez jamais à personne votre mot de passe, un lien de connexion ou un code : nous ne vous les demanderons jamais non plus.</li><li>N’envoyez pas d’argent ni de cartes cadeaux à une personne que vous ne connaissez qu’en ligne.</li><li>Organisez la première rencontre dans un lieu public et dites à un proche où vous allez.</li><li>Ne partagez pas trop tôt d’informations personnelles (adresse, lieu de travail).</li><li>Signalez tout comportement suspect et bloquez la personne.</li></ul>',
            ],
            'in-danger' => [
                'question' => 'Que faire si je me sens en danger ?',
                'answer' => 'En cas de danger immédiat, appelez tout de suite le numéro d’urgence (112 en Europe). Signalez et bloquez ensuite l’utilisateur concerné afin que nous puissions examiner la situation.',
            ],
            'scam-suspicion' => [
                'question' => 'Que faire si je soupçonne un faux profil ou un escroc ?',
                'answer' => 'Signalez-le avec le motif « faux profil » ou « spam » et bloquez-le. N’envoyez jamais d’argent et ne cliquez pas sur les liens suspects envoyés par un inconnu.',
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
                'answer' => 'Avec le bouton <strong>« Télécharger mes données »</strong> de la page <strong>« Mon compte »</strong>, vous obtenez un fichier JSON contenant les données enregistrées pour votre compte : profil, modes de connexion, déclarations juridiques acceptées, coordonnées de facturation, factures, abonnements, historique des paiements, matchs et messages encore existants, ainsi que les likes donnés. Vous pouvez le demander au maximum 3 fois par heure.',
            ],
            'delete-account' => [
                'question' => 'Comment supprimer mon compte ?',
                'answer' => 'En bas de la page <strong>« Mon compte »</strong>, dans la section <strong>« Zone de danger »</strong>, cliquez sur <strong>« Supprimer le compte »</strong>, lisez les informations, cochez la case confirmant que vous les avez comprises et validez (nous pouvons vous demander votre mot de passe ou un code par e-mail). Vos données personnelles (nom, adresse e-mail, numéro de téléphone, profil, photo, position) sont supprimées ou anonymisées, vos matchs, messages et likes sont supprimés, et vous ne pouvez plus vous connecter. La suppression est irréversible.',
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
            'pause-account' => [
                'question' => 'Puis-je mettre mon compte en pause plutôt que de le supprimer ?',
                'answer' => 'Il n’existe pas de mise en pause, mais vous obtenez un résultat similaire en désactivant le partage de position (vous disparaissez ainsi de Découvrir chez les autres), en désactivant les notifications push et en annulant votre abonnement. Votre compte et vos matchs sont ainsi conservés.',
            ],
        ],
    ],

    'subscription' => [
        'title' => 'Formules et abonnement',
        'items' => [
            'plans' => [
                'question' => 'Quelles formules existent et que proposent-elles ?',
                'answer' => '<ul><li><strong>Free</strong> (gratuite) : :limit_free likes par mois, invitations QR :qr_daily_free par jour et :qr_monthly_free par mois.</li><li><strong>Standard :</strong> :limit_standard likes par mois, invitations QR :qr_daily_standard par jour et :qr_monthly_standard par mois.</li><li><strong>Premium :</strong> :limit_premium likes par mois, invitations QR :qr_daily_premium par jour et :qr_monthly_premium par mois.</li><li><strong>Platinum :</strong> likes illimités, invitations QR :qr_daily_platinum par jour et illimitées par mois, ainsi que le choix manuel de la position (vous pouvez aussi chercher depuis une autre ville).</li></ul>Les prix mensuels actuels dans votre devise sont affichés sur la page des formules.',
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
                'answer' => 'Vous revenez aux quotas de la formule Free. Vos matchs et vos conversations sont conservés. Si vous utilisiez une position manuelle avec Platinum, votre position réelle s’applique de nouveau à la prochaine mise à jour de position.',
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
                'answer' => 'Vous ne pouvez accéder qu’à la page de recours : vous pouvez y déposer un recours, vous déconnecter et, si vous y avez droit, vous rétracter de votre abonnement. Pendant la suspension, vous n’apparaissez pas dans le Découvrir des autres et aucun nouveau match ne peut être créé avec vous.',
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
            'restricted' => [
                'question' => 'Je ne peux plus donner de nouveaux likes (« Un match ne peut pas être créé avec cet utilisateur. »), mais mes anciennes conversations fonctionnent. Pourquoi ?',
                'answer' => 'Votre compte fait probablement l’objet d’une restriction temporaire, car des signalements vous concernant ont été reçus et sont en cours d’examen. Pendant ce temps, aucun nouveau match ne peut être créé, mais vos conversations existantes continuent de fonctionner. Si les signalements s’avèrent infondés, la restriction est levée d’elle-même.',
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
            'what-data' => [
                'question' => 'Quelles données conservez-vous à mon sujet ?',
                'answer' => 'Vos données d’inscription et de profil (nom, adresse e-mail, date de naissance, genre, préférence, photo de profil, éventuellement numéro de téléphone), votre position (si vous la partagez), vos matchs, vos likes, vos messages non encore expirés, vos acceptations juridiques et, en cas d’achat, vos données de facturation et de paiement. La liste exacte figure dans le fichier <strong>« Télécharger mes données »</strong>, et les détails dans la politique de confidentialité.',
            ],
            'data-sharing' => [
                'question' => 'Transmettez-vous mes données ?',
                'answer' => 'Nous ne vendons pas vos données. Pour faire fonctionner le service, nous faisons appel à des sous-traitants sous contrat (par exemple Stripe pour les paiements par carte, un prestataire de facturation pour les factures et Amazon Web Services pour l’envoi des SMS). Google et Facebook ne nous transmettent que votre identifiant et votre adresse e-mail, et nous ne publions jamais rien en votre nom. Les détails figurent dans la politique de confidentialité.',
            ],
            'gdpr-rights' => [
                'question' => 'Comment exercer mes droits en matière de protection des données ?',
                'answer' => '<ul><li><strong>Accès, portabilité :</strong> « Télécharger mes données » sur la page Mon compte.</li><li><strong>Rectification :</strong> sur les pages Profil et Mon compte ; pour ce que vous ne pouvez pas y modifier, via la page de signalement.</li><li><strong>Effacement :</strong> « Supprimer le compte » sur la page Mon compte.</li><li><strong>Opposition, limitation, autres demandes :</strong> écrivez-nous via la page de signalement.</li></ul>Les détails figurent dans la politique de confidentialité.',
            ],
            'message-privacy' => [
                'question' => 'Qui peut voir mes messages ?',
                'answer' => 'Uniquement vous et votre interlocuteur. Les messages sont supprimés automatiquement après :chat_ttl_minutes minutes. Exception : si l’un de vous signale l’autre, nous enregistrons au moment du signalement les derniers messages (au maximum :evidence_limit) pour les modérateurs.',
            ],
        ],
    ],

    'travel' => [
        'title' => 'Voyages et changement de région',
        'items' => [
            'temporary-or-permanent' => [
                'question' => 'Je suis à l’étranger et on me demande si je séjourne ici temporairement ou durablement. Que choisir ?',
                'answer' => 'Les documents juridiques peuvent varier selon la région, c’est pourquoi nous posons la question. Si vous êtes simplement en voyage, choisissez <strong>« Je séjourne ici temporairement. »</strong> : les documents de votre propre région continuent de s’appliquer, et ce réglage est rétabli automatiquement à votre retour. Si vous vous êtes installé ici durablement, choisissez <strong>« Il s’agit de mon lieu de résidence permanent. »</strong> : les documents d’ici s’appliquent alors à vous, et vous devrez peut-être les accepter.',
            ],
            'region-blocked' => [
                'question' => '« Cette région est temporairement indisponible. » Qu’est-ce que cela signifie ?',
                'answer' => 'L’application fonctionne sur des serveurs distincts selon la région géographique (par exemple en Europe et en Amérique). Si votre compte change de région plus vite que ce qui serait physiquement possible, nous restreignons par précaution l’accès depuis la nouvelle région pendant :region_cooldown_minutes minutes (à compter du dernier changement). La page indique à partir de quand vous pourrez l’utiliser ; d’ici là, vous pouvez utiliser votre région précédente sans restriction. C’est souvent dû à un VPN : désactivez-le.',
            ],
            'vpn' => [
                'question' => 'Puis-je utiliser un VPN ?',
                'answer' => 'Nous ne l’interdisons pas, mais nous ne le recommandons pas : à cause d’un VPN, nous pouvons détecter un mauvais pays, ce qui peut entraîner des questions de région inutiles, d’autres documents juridiques et une autre devise, une restriction temporaire de région et une position imprécise.',
            ],
            'discover-abroad' => [
                'question' => 'Qui Découvrir affiche-t-il pendant un voyage ?',
                'answer' => 'Avec le partage de position activé, les personnes dans un rayon de :radius_km km autour de votre position actuelle. Avec la formule Platinum, vous pouvez aussi définir manuellement votre ville de destination avant le voyage, dans la section <strong>« Changer de position »</strong> de la page <strong>« Notifications et partage de position »</strong>.',
            ],
            'chat-other-region' => [
                'question' => 'Puis-je discuter avec un match qui se trouve dans une autre région ?',
                'answer' => 'Oui, les messages arrivent aussi dans ce cas. Son statut en ligne n’est cependant pas toujours affiché.',
            ],
            'currency-abroad' => [
                'question' => 'À l’étranger, je vois les prix dans une autre devise. Pourquoi ?',
                'answer' => 'Tant que vous n’avez pas saisi d’adresse de facturation, nous choisissons la devise selon votre position actuelle. Dès que vous enregistrez vos coordonnées de facturation, c’est le pays de votre adresse de facturation qui la détermine.',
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
