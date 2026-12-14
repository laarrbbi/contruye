<?php

/*
 * The «?» beside each value of a template (TemplateHelp): what the value is,
 * told to someone who has never built anything, and Nicolás's own figure for
 * it, as the lesson named in config/template_help.php tells it.
 *
 * Written by us, not by the instructor: the template's labels, formulas and
 * values stay as delivered, and these words are shown beside them, never in
 * their place (constitution II, amendment 2026-12-14).
 *
 * `what` carries no rate and no amount of its own: a legal figure is the
 * template's («Parámetros legales») or the lesson's, never ours. In `example`,
 * {B5} is that cell of Nicolás's run (config/assistant_examples.php), written
 * as the course writes it; any other figure there is one the lesson gives
 * (TemplateHelpTest checks every one against the lesson's text).
 *
 * Translated from lang/es/template_help.php: a draft until a human reviews it.
 */

return [
    'calculators' => [
        // Plantilla 1 · Compra del solar (Module 1).
        '1' => [
            'B4' => [
                'what' => 'La communauté autonome où se trouve le terrain. Chaque communauté fixe ses propres taux d\'ITP et d\'AJD, les impôts de l\'achat : ce que vous payez dépend donc d\'elle.',
                'example' => 'Le terrain de Nicolás se trouve à Alicante : il choisit {B4}.',
            ],
            'B5' => [
                'what' => 'Ce que vous convenez de payer au vendeur pour le terrain, hors impôts et frais. C\'est sur ce prix que se calculent ensuite l\'impôt de l\'achat et les frais de notaire.',
                'example' => 'Nicolás paie {B5} € pour son terrain.',
            ],
            'B6' => [
                'what' => 'C\'est le vendeur qui détermine l\'impôt que paie l\'achat. Si c\'est une entreprise ou un professionnel, l\'achat est soumis à l\'IVA et, en plus, à l\'AJD : choisissez SI (oui). Si c\'est un particulier, il n\'y a pas d\'IVA et vous payez l\'ITP : choisissez NO (non).',
                'example' => 'Le vendeur de Nicolás est un particulier : Nicolás choisit {B6} et paie l\'ITP, pas l\'IVA.',
            ],
            'B7' => [
                'what' => 'Les mètres carrés que la planification vous permet de construire sur le terrain, en additionnant tous les niveaux. On les appelle m² de plancher (m² de techo). Grâce à eux, vous saurez ce que vous coûte le terrain pour chaque mètre que vous pourrez construire.',
                'example' => 'Sur le terrain de Nicolás, on obtient {B7} m² de plancher.',
            ],
            'B8' => [
                'what' => 'Signer l\'acte devant notaire et l\'inscrire au Registre foncier (Registro de la Propiedad) coûte de l\'argent. Ici, vous estimez ce coût en pourcentage du prix ; ensuite, vous demandez un devis au notaire pour l\'affiner.',
                'example' => 'Nicolás l\'estime à environ {B8} du prix, et il a demandé un devis au notaire pour l\'affiner.',
            ],
            'B9' => [
                'what' => 'Les autres frais de l\'achat, en euros. La plus-value municipale est l\'impôt de la mairie sur la hausse de valeur du terrain : c\'est le vendeur qui la paie, sauf si vous en convenez autrement. API désigne l\'agent immobilier : sa commission va ici si c\'est vous qui la payez.',
                'example' => 'Nicolás ne met rien ici : la plus-value municipale, c\'est le vendeur qui la paie.',
            ],
            'B10' => [
                'what' => 'Ce que vous dépensez pour vérifier le terrain avant de l\'acheter : l\'examen juridique et d\'urbanisme (la due diligence), l\'expertise et les études techniques du terrain.',
                'example' => 'Nicolás compte {B10} € de due diligence, d\'expertise et d\'études.',
            ],
            'B13' => [
                'what' => 'Si c\'est une entreprise qui vous vend, vous payez l\'IVA au taux général sur le prix. Ce n\'est pas un coût : votre société l\'avance le jour de l\'achat et la récupère ensuite dans ses déclarations d\'IVA. C\'est pourquoi elle n\'entre pas dans le coût du terrain, mais bien dans l\'argent dont vous avez besoin ce jour-là.',
                'example' => 'Le vendeur de Nicolás est un particulier : il n\'y a pas d\'IVA et cette ligne est à zéro.',
            ],
            'B14' => [
                'what' => 'Actes juridiques documentés : l\'impôt sur l\'acte notarié quand l\'achat est soumis à l\'IVA. C\'est un pourcentage du prix que fixe chaque communauté, et il ne se récupère pas : c\'est un coût du terrain.',
                'example' => 'Nicolás ne le paie pas : il achète à un particulier, et son impôt est l\'ITP.',
            ],
            'B15' => [
                'what' => 'Impôt sur les transmissions patrimoniales : vous le payez quand vous achetez à un particulier, sans IVA. C\'est un pourcentage du prix que fixe chaque communauté, et il ne se récupère pas : c\'est un coût du terrain.',
                'example' => 'Nicolás paie l\'ITP de la Communauté valencienne, 9 % : {B15} sur les {B5} € du terrain.',
            ],
            'B16' => [
                'what' => 'Le notaire et le registre en euros : le prix du terrain multiplié par le pourcentage que vous avez estimé plus haut.',
                'example' => 'Pour Nicolás, cela fait {B16} : environ {B8} du prix.',
            ],
            'B17' => [
                'what' => 'Ce que vous coûte réellement le terrain : le prix plus tout ce que vous ne récupérez pas (l\'ITP ou l\'AJD, le notaire et le registre, la plus-value et les autres frais, la due diligence et les études). L\'IVA n\'y figure pas, parce que vous la récupérez. C\'est le chiffre que vous reportez dans votre étude de faisabilité.',
                'example' => 'Le terrain coûte {B17} à Nicolás : les {B5} € du prix plus l\'ITP, le notaire, le registre et les études.',
            ],
            'B18' => [
                'what' => 'L\'argent que vous devez avoir à disposition le jour de la signature : le coût du terrain plus l\'IVA, s\'il y en a, que vous avancez même si vous la récupérez ensuite.',
                'example' => 'Comme Nicolás ne paie pas d\'IVA, il lui faut autant que ce que lui coûte le terrain : {B17}.',
            ],
            'B19' => [
                'what' => 'Ce que vous coûte le terrain pour chaque mètre carré que vous pouvez construire : le coût du terrain divisé par la constructibilité. Cela sert à comparer des terrains de tailles différentes.',
                'example' => 'Pour Nicolás, cela donne {B19} de plancher.',
            ],
            'B20' => [
                'what' => 'Le pourcentage d\'impôt que le modèle a appliqué à votre achat : l\'AJD de votre communauté si l\'achat est soumis à l\'IVA, ou son ITP sinon. Il vient de la feuille « Parámetros legales » (paramètres légaux), que CONSTRUYE tient à jour.',
                'example' => 'Pour Nicolás, le modèle applique l\'ITP de la Communauté valencienne : 9 %.',
            ],
        ],

        // The professional's «Números gordos del solar» (Module 1).
        'numeros_gordos_solar' => [
            'C4' => [
                'what' => 'La situation du sol selon la planification. « Urbano consolidado » (urbain consolidé) désigne un sol de ville déjà achevé, avec ses rues et ses réseaux, où vous pouvez demander le permis et construire. C\'est une donnée pour votre fiche : le modèle ne s\'en sert pas pour calculer.',
                'example' => 'Le terrain de Nicolás est en sol urbain consolidé, viabilisé.',
            ],
            'C5' => [
                'what' => 'Les mètres carrés de terrain que mesure la parcelle (m²s). Ce ne sont pas ceux que vous pouvez construire : ceux-là sont les m² de plancher, indiqués en dessous.',
                'example' => 'Le terrain de Nicolás mesure {C5} m².',
            ],
            'C6' => [
                'what' => 'Les mètres carrés de plancher (m²t) que vous pouvez construire pour des logements, en additionnant tous les niveaux. C\'est la constructibilité de la zone qui vous les donne.',
                'example' => 'Avec la constructibilité de sa zone, Nicolás obtient {C6} m² de plancher en B+5.',
            ],
            'C7' => [
                'what' => 'Si la planification vous permet de construire aussi des locaux commerciaux ou des bureaux, indiquez ici combien de m² de plancher de cet usage elle vous donne pour chaque m² de terrain. Si vous ne faites que des logements, laissez zéro.',
                'example' => 'Nicolás ne fait que des logements : il laisse zéro.',
            ],
            'C8' => [
                'what' => 'Les m² de plancher de logement : cette ligne reprend la constructibilité résidentielle que vous avez saisie plus haut.',
                'example' => 'Pour Nicolás, {C6} m² de plancher.',
            ],
            'C9' => [
                'what' => 'Les m² de plancher de locaux commerciaux ou de bureaux : la surface du terrain multipliée par la constructibilité de cet usage.',
                'example' => 'Nicolás n\'en a pas : il obtient zéro.',
            ],
            'C10' => [
                'what' => 'Tout ce que vous pouvez construire : les m² de plancher de logement plus ceux de locaux. C\'est sur ce total que se calculent le prix du terrain, le coût et les ventes.',
                'example' => 'Nicolás obtient {C6} m² de plancher au total, tous de logement.',
            ],
            'C11' => [
                'what' => 'La part du terrain que l\'immeuble peut occuper au sol. C\'est une donnée pour votre fiche : le modèle ne s\'en sert pas pour calculer.',
                'example' => 'Nicolás laisse la donnée de l\'exemple du professionnel fourni avec le modèle.',
            ],
            'C12' => [
                'what' => 'Le nombre de niveaux qu\'aura l\'immeuble. On l\'écrit avec le rez-de-chaussée et les niveaux au-dessus : « B+5 », c\'est le rez-de-chaussée (planta baja) plus cinq. C\'est une donnée pour votre fiche : le modèle ne s\'en sert pas pour calculer.',
                'example' => 'L\'immeuble de Nicolás est un {C12}.',
            ],
            'C13' => [
                'what' => 'Ce que vous allez construire avec ces m² de plancher : combien de logements et de quel type. C\'est une donnée pour votre fiche : le modèle ne s\'en sert pas pour calculer.',
                'example' => 'Nicolás obtient 18 logements, dont 2 attiques.',
            ],
            'C14' => [
                'what' => 'Ce que vaut le terrain d\'après ces chiffres : le total de m² de plancher multiplié par l\'incidence foncière que vous indiquez en dessous. Il ne comprend ni impôts, ni notaire, ni registre : cela, vous l\'affinez avec le Modèle 1.',
                'example' => 'Pour Nicolás, le terrain revient à {C14} : {C6} m² de plancher à {C15} € chacun.',
            ],
            'C15' => [
                'what' => 'L\'incidence foncière (repercusión) : ce que vous payez de terrain pour chaque m² de plancher que vous pouvez construire. C\'est la façon habituelle de fixer le prix d\'un terrain, parce qu\'un terrain vaut ce qu\'il permet de construire.',
                'example' => 'Nicolás compte le terrain à {C15} € le m² de plancher.',
            ],
            'C16' => [
                'what' => 'Ce que coûte la viabilisation, pour chaque m² de plancher : rues, trottoirs et réseaux d\'eau, d\'électricité et d\'assainissement. Si le terrain a déjà ses rues et ses réseaux, c\'est zéro.',
                'example' => 'Le terrain de Nicolás est déjà viabilisé : il laisse zéro.',
            ],
            'C17' => [
                'what' => 'Ce que coûte la construction de chaque m² de plancher, au prix d\'aujourd\'hui. Ce coût varie selon les prestations et selon la province : demandez-le à des entreprises de construction de votre secteur. La case contient le prix de l\'exemple du professionnel, qui date de plusieurs années.',
                'example' => 'Nicolás met {C17} €/m², le prix d\'aujourd\'hui pour ses prestations moyen-haut de gamme.',
            ],
            'C18' => [
                'what' => 'Tout ce que coûte encore la promotion en plus du terrain et des travaux : permis, projets et autres frais, estimés en pourcentage du coût de construction.',
                'example' => 'Nicolás compte {C18} de la construction.',
            ],
            'C19' => [
                'what' => 'Ce que vous coûte au total chaque m² de plancher : la construction avec son pourcentage de permis, projets et autres frais, plus la viabilisation, plus le terrain.',
                'example' => 'Pour Nicolás, c\'est la somme de la construction à {C17} €/m², de ses {C18} de permis, projets et autres frais, et du terrain à {C15} €.',
            ],
            'C20' => [
                'what' => 'Ce que vous voulez gagner, en pourcentage sur le coût. Avec ce pourcentage, le modèle calcule à quel prix vous devez vendre.',
                'example' => 'Nicolás vise un bénéfice de {C20} sur le coût.',
            ],
            'C21' => [
                'what' => 'Les m² construits (m²c) d\'un logement ordinaire de votre promotion. Cela sert à passer du prix au mètre au prix d\'un logement.',
                'example' => 'Le logement type de Nicolás fait {C21} m².',
            ],
            'C22' => [
                'what' => 'Le prix auquel vous devriez vendre un logement type, hors IVA : le prix au m² multiplié par les mètres du logement type.',
                'example' => 'Pour Nicolás, un logement type de {C21} m² ressort à environ {C22}, hors IVA.',
            ],
            'C23' => [
                'what' => 'Le prix au m² auquel vous devez vendre pour couvrir le coût et gagner votre bénéfice : le coût de chaque m² de plancher plus ce pourcentage. Comparez-le avec les prix de vente du secteur : si le marché ne le paie pas, les chiffres ne justifient pas ce terrain.',
                'example' => 'Le modèle indique à Nicolás qu\'il doit vendre à {C23}.',
            ],
            'C24' => [
                'what' => 'Ce que vous encaisseriez en vendant tout, hors IVA : le prix au m² multiplié par le total de m² de plancher.',
                'example' => 'Nicolás obtient {C24} pour toute la promotion.',
            ],
            'C25' => [
                'what' => 'Ce que vous gagnez : les ventes moins le coût total de la promotion, avant impôts.',
                'example' => 'Pour Nicolás, ce qui reste de ses {C24} de ventes une fois le coût payé : les {C20} sur le coût qu\'il visait.',
            ],
            'C26' => [
                'what' => 'Le bénéfice divisé par les ventes : ce que vous gagnez sur chaque euro que vous vendez. Ce n\'est pas la même chose que le bénéfice sur le coût : le même bénéfice donne un pourcentage plus bas sur les ventes que sur le coût.',
                'example' => 'Nicolás vise {C20} sur le coût ; mesuré sur les ventes, le pourcentage ressort plus bas.',
            ],
            'C27' => [
                'what' => 'Ce que coûte toute la promotion, terrain compris : le coût de chaque m² de plancher multiplié par le total de m² de plancher.',
                'example' => 'Pour Nicolás : ses {C6} m² de plancher multipliés par ce que lui coûte chacun, avec le terrain, la construction et le reste.',
            ],
        ],

        // Plantilla 2 · Viabilidad rápida y método residual (Module 2).
        '2' => [
            'B4' => [
                'what' => 'La communauté autonome du terrain. C\'est d\'elle que vient l\'impôt de l\'achat du terrain, l\'ITP ou l\'AJD, que fixe chaque communauté.',
                'example' => 'Nicolás indique {B4}.',
            ],
            'B5' => [
                'what' => 'Si c\'est une entreprise qui vous vend le terrain, l\'achat est soumis à l\'IVA et vous payez l\'AJD : choisissez SI (oui). Si c\'est un particulier qui vous le vend, l\'achat n\'est pas soumis à l\'IVA et vous payez l\'ITP : choisissez NO (non). Le modèle applique le taux de votre communauté.',
                'example' => 'Nicolás choisit {B5} : son terrain est sans IVA, parce que c\'est un particulier qui vend.',
            ],
            'B6' => [
                'what' => 'Les m² construits que vous allez vendre au total. C\'est l\'étude d\'implantation de l\'architecte qui vous les donne. Les ventes et le coût des travaux se calculent sur ces m².',
                'example' => 'L\'étude d\'implantation de l\'architecte de Nicolás donne {B6} m² construits.',
            ],
            'B7' => [
                'what' => 'Le nombre de logements de la promotion. Ici, il sert seulement à obtenir le prix moyen de chacun.',
                'example' => 'Nicolás fait {B7} logements.',
            ],
            'B8' => [
                'what' => 'Le prix auquel vous allez vendre chaque m² construit, hors IVA. Vous ne le fixez pas au jugé : il vient de votre étude de marché, en regardant à quel prix vendent les promotions de votre secteur.',
                'example' => 'Son étude de marché donne à Nicolás {B8} € le m² construit, hors IVA.',
            ],
            'B9' => [
                'what' => 'Ce que l\'entreprise de construction vous facture pour chaque m² construit. Ce prix varie selon les prestations et selon la province : demandez des prix à des entreprises de construction de votre secteur.',
                'example' => 'Deux entreprises de construction locales proposent à Nicolás {B9} €/m², pour des prestations moyen-haut de gamme.',
            ],
            'B10' => [
                'what' => 'Ce que coûtent, en euros, la viabilisation de ce qui manque au terrain et le raccordement de l\'immeuble aux réseaux d\'eau, d\'électricité, de gaz, d\'assainissement et de télécommunications. On les oublie facilement.',
                'example' => 'Nicolás compte {B10} € de viabilisation et de raccordements. Il ne les a pas oubliés : les oublier est l\'une des erreurs typiques.',
            ],
            'B11' => [
                'what' => 'Ce que facturent les techniciens pour les projets et pour la direction des travaux : architecte, architecte technique (aparejador) et ingénieurs. On l\'estime en pourcentage du coût de construction.',
                'example' => 'Nicolás laisse les {B11} de la construction que propose le modèle.',
            ],
            'B12' => [
                'what' => 'Ce que vous payez à la mairie pour construire : la taxe de permis et l\'ICIO, l\'impôt sur les constructions. Le taux exact figure dans l\'ordonnance fiscale de votre commune : demandez-la.',
                'example' => 'Nicolás, l\'ordonnance de sa mairie sous les yeux, laisse ce poste à {B12} de la construction.',
            ],
            'B13' => [
                'what' => 'Les assurances du chantier, l\'organisme de contrôle technique (OCT) qui vérifie le projet et les travaux pour l\'assureur, et le contrôle qualité de ce qui se construit. Le tout s\'estime en pourcentage de la construction.',
                'example' => 'Nicolás compte {B13} de la construction.',
            ],
            'B14' => [
                'what' => 'Ce que coûte la vente : la commission de celui qui vend, la publicité et le bureau de vente. On l\'estime en pourcentage des ventes.',
                'example' => 'Nicolás compte {B14} des ventes.',
            ],
            'B15' => [
                'what' => 'Ce que vous coûte l\'argent de la banque : les intérêts, les commissions et les frais du prêt promoteur. Ici, c\'est une première estimation sur les ventes ; elle s\'affine avec le Modèle 3.',
                'example' => 'Nicolás met {B15} des ventes, et il affinera ce chiffre avec la banque.',
            ],
            'B16' => [
                'what' => 'Ce que coûte le fonctionnement de votre entreprise tant que dure la promotion : salaires, bureau et cabinet de conseil.',
                'example' => 'Nicolás compte {B16} des ventes.',
            ],
            'B17' => [
                'what' => 'Ce que vous voulez gagner, en pourcentage des ventes et avant impôts. Avec ce pourcentage, le modèle calcule le maximum que vous pouvez payer pour le terrain. Le cours fixe un minimum : en dessous, le risque n\'est pas compensé.',
                'example' => 'Nicolás vise une marge de {B17} des ventes.',
            ],
            'B18' => [
                'what' => 'Ce que le propriétaire demande pour le terrain, hors impôts. Le modèle le compare au prix maximal que votre marge visée vous permet de payer.',
                'example' => 'Le propriétaire demande {B18} € à Nicolás.',
            ],
            'B21' => [
                'what' => 'Tout ce que vous encaissez si vous vendez tous les logements, hors IVA : les m² construits multipliés par le prix de vente au m².',
                'example' => 'Nicolás obtient des ventes de {B21}.',
            ],
            'B22' => [
                'what' => 'Ce que coûtent les travaux : les m² construits multipliés par le coût de construction au m².',
                'example' => 'Pour Nicolás, les travaux coûtent {B22}, à {B9} €/m².',
            ],
            'B23' => [
                'what' => 'Les honoraires techniques en euros : le coût de construction multiplié par le pourcentage que vous avez saisi plus haut.',
                'example' => 'Pour Nicolás, {B23} : {B11} de la construction.',
            ],
            'B24' => [
                'what' => 'Les permis, l\'ICIO et les taxes en euros : le coût de construction multiplié par leur pourcentage.',
                'example' => 'Pour Nicolás, {B24} : {B12} de la construction.',
            ],
            'B25' => [
                'what' => 'Les assurances, l\'OCT, le contrôle qualité et autres en euros : le coût de construction multiplié par leur pourcentage.',
                'example' => 'Pour Nicolás, {B25} : {B13} de la construction.',
            ],
            'B26' => [
                'what' => 'Le montant de viabilisation et de raccordements que vous avez saisi plus haut, tel quel.',
                'example' => 'Pour Nicolás, {B26}.',
            ],
            'B27' => [
                'what' => 'Ce que coûte la vente, en euros : les ventes multipliées par le pourcentage de commercialisation.',
                'example' => 'Pour Nicolás, {B27} : {B14} des ventes.',
            ],
            'B28' => [
                'what' => 'Les frais financiers en euros : les ventes multipliées par leur pourcentage.',
                'example' => 'Pour Nicolás, {B28} : {B15} des ventes.',
            ],
            'B29' => [
                'what' => 'Les frais généraux en euros : les ventes multipliées par leur pourcentage.',
                'example' => 'Pour Nicolás, {B29} : {B16} des ventes.',
            ],
            'B30' => [
                'what' => 'La somme de tout ce qui précède : ce que coûte la promotion sans compter le terrain. C\'est ce que la méthode résiduelle retranche des ventes.',
                'example' => 'Pour Nicolás, cela fait {B30} de coûts hors terrain.',
            ],
            'B31' => [
                'what' => 'Le pourcentage d\'impôt que paiera l\'achat du terrain : l\'AJD de votre communauté si l\'achat est soumis à l\'IVA, ou son ITP sinon. Il vient de la feuille « Parámetros legales » (paramètres légaux).',
                'example' => 'Pour Nicolás, c\'est son ITP de 9 % qui s\'applique.',
            ],
            'B32' => [
                'what' => 'Le maximum que vous pouvez payer pour le terrain tout en gagnant votre marge visée. C\'est la méthode résiduelle : des ventes, vous retranchez les coûts hors terrain et le bénéfice que vous visez, et ce qui reste est ce que vous pouvez payer pour le terrain, avec son impôt. Si l\'on vous demande plus, négociez ou n\'achetez pas.',
                'example' => 'Pour Nicolás, ce maximum ressort à {B32}. Le propriétaire en demande {B18} €.',
            ],
            'B33' => [
                'what' => 'Ce que vous coûte le terrain si vous le payez au prix demandé : ce prix plus l\'ITP ou l\'AJD. Il ne comprend ni notaire ni registre : cela, vous l\'affinez avec le Modèle 1.',
                'example' => 'Pour Nicolás, {B33} : le terrain avec son ITP de 9 %.',
            ],
            'B34' => [
                'what' => 'Tout ce que coûte la promotion : les coûts hors terrain plus le terrain avec son impôt. C\'est le chiffre que vous apporterez à la banque et que vous reporterez dans le Modèle 3.',
                'example' => 'Nicolás obtient un coût total de {B34}.',
            ],
            'B35' => [
                'what' => 'Ce que vous gagnez : les ventes moins le coût total, avant l\'impôt sur les sociétés.',
                'example' => 'Pour Nicolás, {B35}.',
            ],
            'B36' => [
                'what' => 'Le bénéfice divisé par les ventes : ce que vous gagnez sur chaque euro que vous vendez. C\'est le chiffre avec lequel vous décidez si la promotion en vaut la peine.',
                'example' => 'Nicolás obtient {B36} : il dépasse largement le minimum de 15 %.',
            ],
            'B37' => [
                'what' => 'SÍ (oui) quand le prix demandé pour le terrain ne dépasse pas le prix maximal de la méthode résiduelle ; NO (non) quand il le dépasse. Avec un NO, à ce prix, vous n\'atteignez pas votre marge visée.',
                'example' => 'Nicolás obtient SÍ : la méthode résiduelle lui permet de payer jusqu\'à {B32} et le propriétaire demande {B18} €.',
            ],
            'B38' => [
                'what' => 'Ce que vous payez de terrain pour chaque m² construit : le prix demandé pour le terrain divisé par la constructibilité.',
                'example' => 'Nicolás paie une incidence foncière de 45 € par m² construit.',
            ],
            'B39' => [
                'what' => 'Ce que vaut en moyenne chaque logement, hors IVA : les ventes divisées par le nombre de logements. Comparez-le avec ce que peut payer votre acheteur.',
                'example' => 'Nicolás obtient un prix moyen de {B39} hors IVA.',
            ],
            'B40' => [
                'what' => 'Le même prix moyen avec l\'IVA du logement neuf : ce que paie réellement l\'acheteur.',
                'example' => 'Pour Nicolás, {B40} avec 10 % d\'IVA.',
            ],
        ],

        // Plantilla 3 · Préstamo promotor (Module 5).
        '3' => [
            'B4' => [
                'what' => 'Tout ce que coûte la promotion, terrain compris. Vous le reprenez du Modèle 2. La banque prête un pourcentage de ce coût.',
                'example' => 'Nicolás part du coût total de son Modèle 2 : {B4} €.',
            ],
            'B5' => [
                'what' => 'La part du coût que la banque vous prête. Le reste, c\'est vous qui l\'apportez : ce sont vos fonds propres.',
                'example' => 'Pour Nicolás, la banque finance {B5}.',
            ],
            'B6' => [
                'what' => 'Ce que la banque vous facture chaque année, en pourcentage, pour l\'argent que vous avez déjà tiré sur le prêt. Ce pourcentage vient de l\'offre de la banque.',
                'example' => 'Le prêt de Nicolás est à un taux d\'intérêt de {B6} par an.',
            ],
            'B7' => [
                'what' => 'Ce que la banque facture, une seule fois, pour ouvrir le prêt : un pourcentage du montant prêté.',
                'example' => 'La banque facture à Nicolás des frais de dossier de {B7}.',
            ],
            'B8' => [
                'what' => 'La durée des travaux. La banque ne vous remet pas le prêt d\'un seul coup : vous le tirez peu à peu, à chaque situation de travaux, et vous ne payez des intérêts que sur ce que vous avez déjà tiré.',
                'example' => 'Les travaux de Nicolás durent {B8} mois, pendant lesquels il tire sur le prêt selon les situations de travaux.',
            ],
            'B9' => [
                'what' => 'Le temps qui s\'écoule entre la fin des travaux et la signature des actes avec les acheteurs. Pendant ces mois, vous devez déjà tout le prêt et vous payez des intérêts sur la totalité.',
                'example' => 'Nicolás compte {B9} mois de plus jusqu\'aux actes de vente.',
            ],
            'B10' => [
                'what' => 'Ce que facture la société d\'expertise de la banque : l\'expertise de la promotion et la vérification de l\'avancement des travaux avant chaque tirage du prêt.',
                'example' => 'Entre expertise, notaire et registre, Nicolás compte {B21}.',
            ],
            'B11' => [
                'what' => 'Le prêt promoteur est un prêt hypothécaire : il se signe devant notaire et s\'inscrit au Registre foncier (Registro de la Propiedad). Vous mettez ici ce que coûtent les deux.',
                'example' => 'Entre expertise, notaire et registre, Nicolás compte {B21}.',
            ],
            'B12' => [
                'what' => 'Une hypothèque ne garantit pas seulement l\'argent prêté, mais aussi ses intérêts et ses frais : c\'est pourquoi elle est inscrite pour plus que le prêt. Ici, vous indiquez combien de fois le prêt. Le modèle ne s\'en sert que pour calculer l\'AJD du prêt, plus bas.',
                'example' => 'Nicolás laisse la valeur que propose le modèle.',
            ],
            'B15' => [
                'what' => 'Ce que la banque vous prête : le coût total multiplié par le pourcentage qu\'elle finance.',
                'example' => 'Pour Nicolás, {B15} : {B5} de son coût.',
            ],
            'B16' => [
                'what' => 'Ce que vous devez apporter vous-même : le coût total moins le prêt. Le terrain que vous avez déjà payé compte comme fonds propres.',
                'example' => 'Nicolás apporte {B16}, soit 30 % ; le terrain, déjà payé, y est compté.',
            ],
            'B17' => [
                'what' => 'Les frais de dossier en euros : le montant du prêt multiplié par leur pourcentage.',
                'example' => 'Pour Nicolás, {B17}.',
            ],
            'B18' => [
                'what' => 'Les intérêts que vous payez pendant que vous construisez. Comme le prêt se tire peu à peu, vous devez en moyenne la moitié : le modèle calcule l\'intérêt sur la moitié du prêt pendant les mois de travaux. C\'est une approximation.',
                'example' => 'Pour Nicolás, {B18} sur ses {B8} mois de travaux.',
            ],
            'B19' => [
                'what' => 'Les intérêts de la fin des travaux jusqu\'aux actes. Là, vous devez déjà tout le prêt : l\'intérêt se calcule sur la totalité du montant.',
                'example' => 'Pour Nicolás, {B19} sur ces {B9} mois.',
            ],
            'B20' => [
                'what' => 'L\'impôt sur l\'acte du prêt, quand c\'est au promoteur de le payer. Le taux vient de la feuille « Parámetros legales » (paramètres légaux) ; la note du modèle dit qui le paie aujourd\'hui.',
                'example' => 'Pour Nicolás, cette ligne est à zéro.',
            ],
            'B21' => [
                'what' => 'La somme de l\'expertise et de la vérification des situations de travaux, plus le notaire et le registre du prêt.',
                'example' => 'Pour Nicolás, {B21}.',
            ],
            'B22' => [
                'what' => 'Tout ce que vous coûte le prêt : les frais de dossier, les intérêts pendant les travaux et ceux de l\'attente jusqu\'aux actes, l\'AJD s\'il y en a, et l\'expertise, le notaire et le registre.',
                'example' => 'Pour Nicolás, {B22} : un peu moins que les 165.407,45 € qu\'il avait prévus dans le Modèle 2.',
            ],
            'B23' => [
                'what' => 'Le coût financier en pourcentage du coût total : de combien le financement renchérit la promotion. Comparez-le avec ce que vous aviez estimé dans le Modèle 2.',
                'example' => 'Pour Nicolás, environ {B23} du coût.',
            ],
            'B24' => [
                'what' => 'L\'IVA de ces factures. Ce n\'est pas un coût : votre société la paie et la récupère ensuite dans ses déclarations d\'IVA.',
                'example' => 'Nicolás la paie avec les factures de l\'expertise, du notaire et du registre, puis il la récupère.',
            ],
        ],

        // Plantilla 4 · Control de costes de obra (Module 7).
        '4' => [
            'A4' => [
                'what' => 'Les parties entre lesquelles se divise le budget des travaux : terrassements, fondations, structure… Suivre le coût par chapitres vous dit où il dérive. Les douze que contient le modèle sont un exemple : remplacez-les par ceux de votre contrat.',
                'example' => 'Nicolás utilise les chapitres du budget de son contrat clé en main.',
            ],
            'B4' => [
                'what' => 'Ce que vous avez signé avec l\'entreprise de construction pour chaque chapitre. C\'est la référence : tout le reste se compare à cette colonne.',
                'example' => 'Le budget de Nicolás s\'élève à {B17}.',
            ],
            'C4' => [
                'what' => 'Ce qui a déjà été fait et certifié de chaque chapitre depuis le début des travaux. Chaque mois, le directeur de l\'exécution mesure les travaux faits et les certifie dans une situation de travaux ; « a origen » (à l\'origine) signifie que vous additionnez toutes les situations, pas seulement celle du mois.',
                'example' => 'À mi-chantier, pour Nicolás, le cumul certifié à l\'origine s\'élève à {C17}.',
            ],
            'D4' => [
                'what' => 'Ce que vous pensez aujourd\'hui que chaque chapitre finira par coûter à la fin des travaux : le budget plus les avenants et les surcoûts que vous connaissez déjà. Mettez cette prévision à jour chaque mois.',
                'example' => 'La prévision de coût final de Nicolás ressort à {D17}.',
            ],
            'E4' => [
                'what' => 'Ce qui reste à certifier de chaque chapitre : la prévision finale moins le cumul certifié à l\'origine. Ce sont les travaux qu\'il vous reste à payer.',
                'example' => 'Pour Nicolás : les {D17} de sa prévision finale moins les {C17} déjà certifiés.',
            ],
            'F4' => [
                'what' => 'L\'écart de chaque chapitre par rapport au montant du contrat : la prévision finale moins le budget. En positif, le chapitre coûte plus que ce qui a été signé.',
                'example' => 'Pour Nicolás, les travaux coûtent {F17} de plus que le montant du contrat ; ce qui pèse le plus, les finitions : {F12} de plus.',
            ],
            'G4' => [
                'what' => 'Le même écart en pourcentage du budget du chapitre : il vous dit s\'il est grand ou petit au regard de ce que pèse ce chapitre.',
                'example' => 'Sur l\'ensemble des travaux, Nicolás obtient {G17}.',
            ],
            'B17' => [
                'what' => 'La somme des chapitres dans chaque colonne : le budget de l\'ensemble des travaux, le montant certifié à ce jour, la prévision finale, ce qui reste à certifier et l\'écart total.',
                'example' => 'Nicolás : budget, {B17} ; cumul certifié à l\'origine, {C17} ; prévision finale, {D17}.',
            ],
            'B19' => [
                'what' => 'La part de chaque situation de travaux que vous ne payez pas encore à l\'entreprise de construction : vous la gardez comme garantie que l\'entreprise corrigera les défauts, et vous la lui restituez une fois passé le délai que fixe le contrat.',
                'example' => 'Le contrat de Nicolás retient {B19}, qu\'il ne restituera qu\'un an après la réception.',
            ],
            'B20' => [
                'what' => 'Ce que vous avez retenu à ce jour à l\'entreprise de construction : le cumul certifié à l\'origine multiplié par le pourcentage de retenue.',
                'example' => 'Nicolás a retenu à ce jour {B20}.',
            ],
            'B21' => [
                'what' => 'L\'IVA des situations de travaux. Vous la payez à l\'entreprise de construction avec chaque situation et votre société la récupère ensuite : ce n\'est pas un coût des travaux.',
                'example' => 'Nicolás la paie avec chaque situation : elle est comprise dans les {B24} qu\'il doit payer à ce jour.',
            ],
            'B22' => [
                'what' => 'La part des travaux déjà réalisée : le cumul certifié à l\'origine divisé par la prévision finale.',
                'example' => 'Nicolás en est à {B22} des travaux exécutés.',
            ],
            'B23' => [
                'what' => 'L\'écart de l\'ensemble des travaux en pourcentage : de combien la prévision finale s\'écarte du budget du contrat. S\'il ne tient pas dans votre réserve pour imprévus, il faut agir.',
                'example' => 'Nicolás obtient {G17} : cet écart tient dans sa réserve pour imprévus, mais il ne le laisse pas filer.',
            ],
            'B24' => [
                'what' => 'Ce que vous devez payer à l\'entreprise de construction pour ce qui est certifié à ce jour : le montant certifié plus son IVA, moins ce que vous retenez en garantie.',
                'example' => 'Pour Nicolás, {B24}.',
            ],
        ],

        // Plantilla 5 · Plan de ventas y cobros (Module 8).
        '5' => [
            'B4' => [
                'what' => 'Le nombre de logements que vous vendez dans la promotion.',
                'example' => 'Nicolás vend {B4} logements.',
            ],
            'B5' => [
                'what' => 'Ce que vaut en moyenne chaque logement, hors IVA. Vous le reprenez de votre étude de faisabilité (Modèle 2).',
                'example' => 'Ceux de Nicolás valent {B5} € en moyenne, hors IVA.',
            ],
            'B6' => [
                'what' => 'La première somme que vous remet l\'acheteur, pour que vous lui gardiez le logement jusqu\'à la signature du contrat privé. Elle est ensuite déduite de ce qu\'il paie au contrat.',
                'example' => 'Nicolás demande {B6} € de réservation.',
            ],
            'B7' => [
                'what' => 'La part du prix que l\'acheteur paie à la signature du contrat privé de vente, quand le logement est encore en construction.',
                'example' => 'Nicolás encaisse {B7} du prix au contrat privé.',
            ],
            'B8' => [
                'what' => 'La part du prix que l\'acheteur paie par échéances mensuelles tant que durent les travaux.',
                'example' => 'Nicolás échelonne encore {B8} pendant les travaux.',
            ],
            'B9' => [
                'what' => 'Le nombre d\'échéances mensuelles sur lesquelles se répartit la part échelonnée.',
                'example' => 'Nicolás la répartit en {B9} échéances.',
            ],
            'B10' => [
                'what' => 'Votre rythme de vente : combien de logements vous comptez vendre chaque mois. Il dépend de ce qu\'absorbe le marché de votre secteur.',
                'example' => 'Nicolás table sur un rythme de {B10} logements par mois.',
            ],
            'B13' => [
                'what' => 'Ce que l\'acheteur paie réellement pour un logement : le prix moyen plus l\'IVA du logement neuf.',
                'example' => 'Ceux de Nicolás, {B13} IVA comprise.',
            ],
            'B14' => [
                'what' => 'La réservation que vous avez saisie plus haut : la première somme que vous encaissez pour chaque logement.',
                'example' => 'Nicolás encaisse {B6} € de réservation.',
            ],
            'B15' => [
                'what' => 'Ce que paie l\'acheteur à la signature du contrat privé : son pourcentage du prix, IVA comprise, moins la réservation qu\'il a déjà versée.',
                'example' => 'Pour Nicolás, {B15} IVA comprise, réservation déduite.',
            ],
            'B16' => [
                'what' => 'Ce que paie l\'acheteur chaque mois pendant la construction : la part échelonnée, IVA comprise, répartie sur le nombre de mois que vous avez saisi.',
                'example' => 'Nicolás obtient {B9} échéances de {B16}.',
            ],
            'B17' => [
                'what' => 'Ce qui reste à payer le jour de l\'acte, quand vous livrez le logement : le prix IVA comprise moins tout ce qui a été encaissé avant.',
                'example' => 'Pour Nicolás, {B17} : les 80 % restants.',
            ],
            'B18' => [
                'what' => 'Tout ce que l\'acheteur vous avance avant de recevoir le logement : la réservation, le contrat et les échéances. Ce sont les sommes versées d\'avance (cantidades a cuenta), et vous devez les garantir par une caution ou une assurance.',
                'example' => 'Nicolás encaisse {B18} par logement avant la livraison.',
            ],
            'B21' => [
                'what' => 'Ce que vous encaissez pour tous les logements, hors IVA : le nombre de logements multiplié par le prix moyen.',
                'example' => 'Pour Nicolás : {B4} logements à {B5} € en moyenne.',
            ],
            'B22' => [
                'what' => 'L\'IVA que vous encaissez auprès des acheteurs à chaque paiement. Elle n\'est pas à vous : vous la déclarez et la versez à l\'administration fiscale, après en avoir déduit l\'IVA que vous avez vous-même payée.',
                'example' => 'Celle de toute la promotion de Nicolás : {B22}.',
            ],
            'B23' => [
                'what' => 'Ce que paient au total les acheteurs : les ventes plus leur IVA.',
                'example' => 'Pour Nicolás : {B4} logements à {B13} chacun, IVA comprise.',
            ],
            'B24' => [
                'what' => 'Ce que vous aurez encaissé de tous les acheteurs avant la livraison : c\'est le montant que votre caution ou votre assurance doit couvrir.',
                'example' => 'Nicolás doit garantir {B24} de sommes versées d\'avance ; il le fait avec les cautions de sa banque.',
            ],
            'B25' => [
                'what' => 'Le temps qu\'il vous faut pour tout vendre à votre rythme : le nombre de logements divisé par ceux que vous vendez chaque mois.',
                'example' => 'Il faut {B25} mois à Nicolás pour tout vendre.',
            ],
            'B26' => [
                'what' => 'La part du prix total que vous encaissez avant la livraison : les sommes versées d\'avance divisées par les ventes IVA comprise.',
                'example' => 'Pour Nicolás, 80 % restent pour l\'acte : tout le reste, il l\'encaisse avant.',
            ],
        ],
    ],

    // The professional template (PLANTILLA_LIBRE_corregida): Financials, the extra.
    'professional' => [
        // What the package's 24-home example does with a cell.
        'example' => [
            'set' => 'L\'exemple met ici {valor}.',
            'default' => 'L\'exemple ne touche pas à cette case : elle garde la valeur du modèle, {valor}.',
            'formula' => 'L\'exemple laisse cette case vide : le modèle la calcule avec sa formule.',
            'empty' => 'L\'exemple n\'utilise pas cette case : il la laisse vide.',
        ],

        'inputs' => [
            // General.
            'name' => 'Le nom de votre promotion. Il apparaît dans les en-têtes des feuilles et ne change aucun calcul.',
            'kind' => 'Une description du type de promotion. Elle apparaît dans les en-têtes des feuilles et ne change aucun calcul.',

            // Superficies por elemento: the element of the row, then what its column asks.
            'el_home' => 'Les logements de la promotion.',
            'el_linked_garage' => 'Les places de garage qui sont liées à un logement et livrées avec lui.',
            'el_free_garage' => 'Les places de garage qui ne sont liées à aucun logement.',
            'el_storage' => 'Les caves (trasteros) qui sont liées à un logement.',
            'el_terrace' => 'Les terrasses des logements.',
            'el_unlinked' => 'D\'autres éléments qui ne sont liés à aucun logement, comme un local de stockage.',
            'el_premises' => 'Les locaux commerciaux de la promotion, si elle en a.',
            'el_other' => 'Ce qui est construit pour d\'autres usages, s\'il y en a.',
            'el_units' => 'Dans cette case, vous indiquez combien il y a d\'unités dans toute la promotion.',
            'el_area' => 'Dans cette case, vous indiquez les mètres carrés construits d\'une unité, en moyenne. Les mètres construits comptent les murs : il y en a plus que de mètres utiles, ceux sur lesquels on marche.',
            'el_cost' => 'Dans cette case, vous indiquez ce que coûte la construction de chaque mètre carré, hors IVA. C\'est un coût de construction, pas un prix de vente : les mètres construits multipliés par ce coût donnent le montant de construction.',
            'homes_models' => 'Ce nombre doit être égal à la somme des logements de « Modelos de vivienda » (types de logement).',
            'homes_area' => 'Avec cette moyenne et le nombre de logements, le modèle obtient la surface construite de tous les logements, et il la répartit entre les types de logement selon leurs mètres utiles.',
            'linked_check' => 'Attention : le modèle ne calcule pas avec cette case. Les mètres de garage, de cave et de terrasse, il les prend dans « Elementos vinculados por modelo » (éléments liés par type de logement). Ce que vous écrivez ici sert de vérification : les unités multipliées par leur surface doivent donner le même résultat que la somme des types de logement.',

            // Modelos de vivienda.
            'model_count' => 'Le nombre de logements de ce type (modelo). Un type regroupe les logements qui ont la même surface. La somme de tous les types doit être égale au nombre de logements de « Superficies por elemento » (surfaces par élément).',
            'model_area' => 'Les mètres carrés utiles d\'un logement de ce type : ceux sur lesquels on marche, sans compter les murs. Les mètres construits, vous ne les écrivez pas : le modèle les calcule en répartissant entre les types la surface construite de tous les logements.',

            // Elementos vinculados por modelo.
            'linked_garage' => 'Les mètres carrés construits de garage que comporte chaque logement de ce type.',
            'linked_storage' => 'Les mètres carrés construits de cave (trastero) que comporte chaque logement de ce type.',
            'linked_terrace' => 'Les mètres carrés construits de terrasse que comporte chaque logement de ce type.',
            'linked_use' => 'Avec ces mètres, et avec le coût au mètre carré de « Superficies por elemento » (surfaces par élément), le modèle calcule ce que coûte leur construction. Ils comptent aussi pour la tranche d\'honoraires des projets, qui dépend de la surface.',

            // Suelo.
            'month_zero' => 'Le mois où démarre la promotion. Le cash-flow, la feuille des encaissements et des décaissements mois par mois, commence le mois suivant et dure 48 mois : si un paiement tombe en dehors, le modèle le signale à côté de cette case après le calcul.',
            'land_vat' => 'Cela dépend de qui vous vend le terrain. Si c\'est une entreprise ou un professionnel, l\'achat est soumis à l\'IVA et, en plus, à l\'AJD de votre communauté : choisissez SI (oui). Si c\'est un particulier, il n\'y a pas d\'IVA et vous payez l\'ITP : choisissez NO (non). Les taux figurent dans la feuille « Parámetros legales » (paramètres légaux).',
            'community' => 'La communauté autonome où se trouve le terrain. Chaque communauté fixe son ITP et son AJD, les impôts de l\'achat : ce que vous payez dépend donc d\'elle. Les taux figurent dans la feuille « Parámetros legales » (paramètres légaux).',
            'land_interest' => 'Si vous payez une partie du terrain plus tard, le vendeur peut vous facturer un intérêt pour cette attente. Vous indiquez ici cet intérêt, par an. Le modèle le compte jour par jour, du premier paiement jusqu\'à la date de chaque paiement différé ; si vous payez tout en une fois, il n\'a aucun effet.',
            'land_price' => 'Ce que vous convenez de payer au vendeur pour le terrain, hors impôts et frais. C\'est sur ce prix que le modèle calcule le notaire, le registre, l\'impôt de l\'achat et l\'API (agent immobilier).',
            'land_agent' => 'La commission de l\'API, l\'agent immobilier, et d\'autres frais de l\'achat. Vous écrivez ici un pourcentage du prix du terrain, pas un montant.',

            // Forma de pago del suelo.
            'land_first_date' => 'La date du premier paiement du terrain, que le modèle appelle « Opción de compra » (option d\'achat). Il la prend aussi comme date de l\'acte notarié : ce jour-là, il compte le notaire, le registre et l\'impôt de l\'achat. Dans ce calculateur, le premier paiement est toujours le prix total du terrain.',
            'land_guaranteed' => 'Indiquez si ce paiement est documenté par des effets garantis (efectos avalados) : des lettres de change dont une banque se porte caution, c\'est-à-dire dont elle répond si vous ne payez pas. Avec SI (oui), le modèle ajoute au coût du terrain ce que coûtent cette caution et les droits de timbre des lettres de change ; avec NO (non), rien.',
            'land_next_date' => 'La date de ce paiement différé du terrain. S\'il n\'y a pas d\'autre paiement que le premier, laissez la case vide.',
            'land_next_amount' => 'Le montant de ce paiement différé. Attention : dans ce calculateur, le premier paiement est toujours le prix total du terrain, si bien que ce que vous écrivez ici s\'ajoute à ce prix. S\'il n\'y a pas d\'autre paiement que le premier, laissez la case vide.',
            'guarantee_date' => 'La date à laquelle est signée la caution des paiements garantis. À partir de ce jour, le modèle compte ce que coûte la caution jusqu\'à l\'échéance de chaque paiement, et c\'est ce jour-là qu\'il inscrit le paiement des cautions et des droits de timbre. Si aucun paiement n\'est garanti, cette date n\'a aucun effet.',

            // Construcción.
            'works_start' => 'La date de début des travaux. À partir de là, le modèle répartit les situations de travaux (certificaciones) mois par mois : chaque mois, l\'entreprise de construction certifie les travaux faits et vous les facture.',
            'works_pay_days' => 'Le nombre de jours après lesquels vous payez chaque situation de travaux (certificación) à l\'entreprise de construction. Le modèle retarde le paiement d\'autant de jours dans le cash-flow.',
            'works_interest' => 'L\'intérêt annuel que l\'entreprise de construction vous facture pour attendre ces jours avant d\'être payée. Le modèle le calcule sur chaque situation de travaux et l\'ajoute au coût des travaux. Si elle ne vous facture rien, mettez zéro.',
            'works_retention' => 'La part de chaque situation de travaux que vous ne payez pas sur le moment : vous la retenez comme garantie que les travaux sont bien faits. Le modèle la paie à la fin des travaux. Elle ne change pas le montant des travaux, seulement le moment où il est payé.',
            'works_guarantee' => 'Une caution sur les travaux, en pourcentage de leur montant. Le modèle calcule seulement à combien elle s\'élève et l\'affiche dans la feuille « Estudio Económico » (étude économique) : il n\'ajoute aucun coût.',
            'works_months' => 'Le nombre de mois que durent les travaux, de 1 à 24. Avec ce nombre, le modèle choisit la courbe de chantier : la part du total qui est certifiée chaque mois.',
            'works_quality' => 'Ce que coûte le contrôle qualité des travaux, le laboratoire qui teste les matériaux, en pourcentage du montant de construction. Le modèle l\'ajoute au chapitre « Proyectos » (études et projets).',

            // Urbanización.
            'urb_amount' => 'Ce que coûtent les travaux de viabilisation (urbanización), si le terrain en a besoin : le doter d\'équipements comme l\'accès carrossable, l\'eau, l\'assainissement et l\'électricité. Si le terrain en dispose déjà, mettez zéro.',
            'urb_start' => 'La date de début des travaux de viabilisation. À partir de là, le modèle répartit leurs situations de travaux mois par mois.',
            'urb_pay_days' => 'Le nombre de jours après lesquels vous payez chaque situation de travaux de la viabilisation. Le modèle retarde le paiement d\'autant de jours dans le cash-flow.',
            'urb_interest' => 'L\'intérêt annuel que l\'on vous facture pour attendre ces jours avant d\'être payé pour la viabilisation. Le modèle l\'ajoute au coût de la viabilisation. Si l\'on ne vous facture rien, mettez zéro.',
            'urb_retention' => 'La part de chaque situation de travaux de la viabilisation que vous retenez en garantie et que vous payez quand la viabilisation est terminée. Elle ne change pas son montant, seulement le moment où il est payé.',
            'urb_guarantee' => 'Une caution sur la viabilisation, en pourcentage de son montant. Le modèle calcule seulement à combien elle s\'élève : il n\'ajoute aucun coût.',
            'urb_months' => 'Le nombre de mois que durent les travaux de viabilisation, de 1 à 24. Avec ce nombre, le modèle choisit leur courbe de situations de travaux.',
            'urb_quality' => 'La situation de travaux (certificación) du contrôle qualité de la viabilisation, en pourcentage de son montant. Le modèle l\'ajoute au coût de la viabilisation.',
            'urb_safety' => 'La situation de travaux (certificación) de la sécurité de la viabilisation, en pourcentage de son montant. Le modèle l\'ajoute au coût de la viabilisation.',

            // Proyectos.
            'typology' => 'Indiquez si vous construisez un immeuble collectif (bloque) ou des maisons (chalets). Avec la typologie changent les tarifs de l\'OCT et de l\'assurance décennale. L\'OCT est l\'organisme de contrôle technique qui vérifie le projet et les travaux : c\'est l\'assureur de la décennale qui l\'exige. L\'assurance décennale est l\'assurance obligatoire qui couvre pendant dix ans les dommages structurels du bâtiment.',

            // Licencias y tributos.
            'lic_cedula' => 'La taxe de la mairie pour le certificat d\'urbanisme (cédula urbanística), le document qui dit ce que l\'on peut construire sur le terrain, ou pour l\'alignement officiel, la ligne qui sépare le terrain de la rue.',
            'lic_calas' => 'Ce que facture la mairie pour les tranchées (calas) que l\'on ouvre dans la rue pour raccorder les réseaux, et pour la palissade du chantier (vallas).',
            'lic_request' => 'La taxe que vous payez à la mairie en demandant le permis de construire (licencia de obras).',
            'lic_icio' => 'L\'impôt sur les constructions, installations et ouvrages : la mairie le perçoit pour la réalisation des travaux.',
            'lic_occupation' => 'La taxe du permis de première occupation, celui qui atteste que la construction achevée respecte la réglementation et peut être habitée.',
            'lic_iae' => 'L\'IAE, l\'impôt sur les activités économiques, et les autres impôts et taxes que vous voulez prévoir.',
            'lic_base' => 'Dans cette case, vous écrivez un pourcentage du montant de construction.',
            'lic_town' => 'Chaque mairie fixe ce pourcentage dans son ordonnance fiscale : consultez celle de la vôtre.',

            // Acometidas.
            'conn_water' => 'Le raccordement à l\'eau : relier le bâtiment au réseau de la compagnie des eaux.',
            'conn_power' => 'Le raccordement à l\'électricité : relier le bâtiment au réseau du distributeur d\'électricité.',
            'conn_gas' => 'Le raccordement au gaz : relier le bâtiment au réseau de gaz.',
            'conn_phone' => 'Le raccordement au téléphone : relier le bâtiment au réseau de télécommunications.',
            'conn_waste' => 'Les frais d\'ordures ménagères, que le modèle compte avec les raccordements.',
            'conn_net' => 'Le montant s\'écrit en euros et hors IVA, pour toute la promotion.',
            'default_2002' => 'Si vous laissez la case vide, le modèle met un montant par logement aux prix de 2002 : demandez un devis actuel et écrivez-le à la place.',

            // Varios.
            'board' => 'Ce que perçoit par mois chaque membre du conseil d\'administration de la coopérative (consejo rector), l\'organe qui la dirige. Le modèle le multiplie par 5 membres du conseil et 24 mois. Si vous laissez la case vide, il met un montant aux prix de 2002 ; si vous êtes vous-même le promoteur et qu\'il n\'y a pas de coopérative, mettez zéro.',

            // Préstamo hipotecario.
            'loan_share' => 'La part du coût total de la promotion que vous empruntez à la banque. C\'est de ce pourcentage que vient le montant du prêt hypothécaire.',
            'loan_rate' => 'L\'intérêt annuel du prêt. Le modèle calcule les intérêts jour par jour sur ce que vous avez déjà tiré et les paie chaque trimestre.',
            'loan_retention' => 'La part du prêt que la banque retient jusqu\'à la fin des travaux, en pourcentage du prêt.',
            'loan_first' => 'La première somme que vous tirez sur le prêt, en euros. Si vous laissez la case vide, le modèle la calcule comme une part du prix du terrain. Le reste du prêt se tire au rythme des situations de travaux.',
            'loan_first_date' => 'La date à laquelle vous demandez à la banque ce premier tirage du prêt.',
            'loan_works_date' => 'La date à partir de laquelle la banque vous verse le reste du prêt, mois par mois, au rythme des situations de travaux.',
            'loan_retention_date' => 'La date à laquelle la banque verse la part du prêt qu\'elle avait retenue. Jusqu\'à ce jour, le modèle compte les intérêts du prêt comme un coût de la promotion.',
            'loan_fee' => 'Ce que facture la banque pour ouvrir le prêt, en pourcentage de son montant. Cela se paie une seule fois.',

            // Gestión.
            'mgmt_share' => 'Ce que facture la société de gestion (gestora), l\'entreprise qui conduit la promotion pour le compte de la coopérative. C\'est un pourcentage que le modèle applique au coût de tout le reste : terrain, viabilisation, projets, travaux, divers et frais financiers.',
            'mgmt_months' => 'Le nombre de mois sur lesquels se répartit le paiement de la gestion.',
            'mgmt_start' => 'La date à laquelle commence le paiement de la gestion.',

            // Ritmo de captación de socios.
            'members' => 'Le nombre d\'associés (socios) qui entrent dans la coopérative ce mois-là : ce sont eux qui auront les logements. De ce rythme dépendent le moment où rentre leur argent, les apports et les mensualités, et le moment où se paie leur recrutement.',

            // Entradas y mensualidades.
            'entry_percent' => 'L\'apport (entrada) que verse chaque associé à son inscription, en pourcentage de sa contribution : ce que lui coûte son logement sans compter le prêt hypothécaire.',
            'entry_fixed' => 'L\'apport (entrada) que verse chaque associé à son inscription, en montant fixe en euros.',
            'entry_one' => 'Remplissez l\'apport en pourcentage ou en montant fixe, jamais les deux : si les deux sont remplis, le modèle ne compte aucun apport.',
            'instalments' => 'Le nombre de mensualités sur lesquelles chaque associé paie le reste de sa contribution, ce qui reste après l\'apport. Le prêt hypothécaire arrive à la fin, avec l\'acte notarié.',

            // Reparto del coste por elemento.
            'share' => 'Dans cette case, vous indiquez quelle part du coût total de la promotion vous voulez affecter à cet élément. Avec cette répartition, le modèle calcule ce que coûte chaque logement avec ses éléments liés. « Locales » (locaux commerciaux) ne se remplit pas : cette ligne reçoit ce qui manque pour atteindre le total.',
            'share_auto' => 'Si vous laissez la case vide, le modèle met le pourcentage initial qu\'il calcule lui-même pour cet élément.',

            // Proyectos (importes manuales).
            'mp_parcelling' => 'Les honoraires du projet de lotissement (parcelación) ou de délimitation et de l\'étude de détail : des documents d\'urbanisme dont certains terrains ont besoin avant de pouvoir être construits.',
            'mp_compensation' => 'Les honoraires du projet de compensation (compensación), celui qui répartit entre les propriétaires d\'un périmètre les charges et les droits de sa viabilisation.',
            'mp_board' => 'D\'autres frais de l\'association de compensation (junta de compensación), le groupement de propriétaires qui viabilise un périmètre.',
            'mp_urbanisation' => 'Les honoraires du projet de viabilisation : le projet technique des travaux de viabilisation.',
            'mp_safety' => 'Les honoraires du projet de sécurité et hygiène des travaux de viabilisation.',
            'mp_direction' => 'Les honoraires de la direction des travaux de viabilisation (dirección facultativa superior) : le technicien qui dirige ces travaux.',
            'mp_surveyor' => 'Les honoraires de l\'architecte technique (aparejador) qui dirige l\'exécution de la viabilisation.',
            'manual' => 'C\'est un montant que vous écrivez à la main, en euros et hors IVA, seulement si votre promotion en a besoin : le modèle ne le calcule pas. Il s\'ajoute au chapitre « Proyectos » (études et projets).',

            // Pólizas de crédito.
            'credit' => 'Une ligne de crédit (póliza de crédito) est de l\'argent que la banque met à votre disposition jusqu\'à un plafond, pour couvrir les creux de trésorerie. Le modèle en accepte jusqu\'à trois ; si vous n\'avez pas besoin de l\'une d\'elles, laissez-la vide.',
            'credit_rate' => 'Dans cette case, vous indiquez l\'intérêt annuel de la ligne de crédit. Le modèle le compte jour par jour sur les sommes tirées.',
            'credit_start' => 'Dans cette case, vous indiquez la date à laquelle vous tirez l\'argent de la ligne de crédit.',
            'credit_end' => 'Dans cette case, vous indiquez la date à laquelle vous remboursez les sommes tirées. Elle doit tomber le même jour du mois que la date de demande (fecha de petición) : sinon, le modèle n\'inscrit pas le remboursement.',
            'credit_amount' => 'Dans cette case, vous indiquez l\'argent que vous tirez de la ligne de crédit à la date de demande (fecha de petición). Dans ce calculateur, seul ce premier tirage s\'écrit, et le plafond de la ligne de crédit est la somme tirée.',
            'credit_fee' => 'Dans cette case, vous indiquez ce que facture la banque pour ouvrir la ligne de crédit, en pourcentage de son plafond.',
        ],

        // The rows of the cost summary. The examples are the professional's real one, as Lesson F.3 reads it.
        'results' => [
            'note' => 'C\'est l\'exemple réel du professionnel, 1 logement de 200 m², avec les impôts de 2002 : vos chiffres sont calculés avec ceux en vigueur.',
            'land' => [
                'what' => 'Tout ce que coûte l\'acquisition du terrain : le prix, le notaire et le registre, l\'impôt de l\'achat, les intérêts, les cautions et les droits de timbre des paiements différés, et l\'API (agent immobilier).',
                'example' => '53.100 € = 50.000 € de terrain + 50 € de notaire + 50 € de registre + 500 € d\'AJD (1 %) + 2.500 € d\'API et divers (5 %).',
            ],
            'works' => [
                'what' => 'Ce que coûtent les travaux : ce que vous payez à l\'entreprise de construction, chaque mois une situation de travaux et à la fin la retenue, plus l\'OCT et l\'assurance décennale. Si vous la payez avec un intérêt de paiement différé, cet intérêt aussi.',
                'example' => '180.935,33 € = 163.400 € de montant + 8.600 € de retenue + 3.606,07 € d\'OCT + 5.329,26 € d\'assurance décennale.',
            ],
            'urbanisation' => [
                'what' => 'Ce que coûtent les travaux de viabilisation (urbanización), s\'il y en a : leur montant, certifié mois par mois comme pour la construction, plus leurs situations de contrôle qualité et de sécurité.',
                'example' => '0,00 € : dans cet exemple, il n\'y a pas de viabilisation.',
            ],
            'projects' => [
                'what' => 'Les honoraires des techniciens : les études du terrain, les projets de base et d\'exécution, les directions des travaux, les projets d\'installations, la sécurité, les rapports et le contrôle qualité.',
                'example' => '38.754,09 € = 9.015,18 € d\'études topographique et géotechnique + 6.536 € de projet de base + 4.902 € d\'exécution + 4.902 € + 4.902 € de directions + 4.597,74 € de rapports techniques + 2.580 € de contrôle qualité + 193,60 € de projets d\'installations + 193,60 € de direction de l\'ingénieur des installations + 865,85 € de sécurité et hygiène + 66,11 € de manuel d\'entretien.',
            ],
            'licences' => [
                'what' => 'Les taxes et les impôts municipaux des travaux : le certificat d\'urbanisme (cédula), les tranchées et les palissades (calas y vallas), la taxe du permis de construire, l\'ICIO, la première occupation et d\'autres taxes. Le modèle les calcule en pourcentage du montant de construction.',
                'example' => '7.740,00 €, soit 2,4 % du coût total.',
            ],
            'sundries' => [
                'what' => 'Les autres frais : les frais juridiques (notaire, registre et AJD de l\'ouvrage neuf et de la division horizontale), les raccordements, les fournitures, les loyers, les audits et les assurances, dont celle des sommes versées d\'avance (cantidades a cuenta) par les associés. Dans une coopérative, aussi les frais du conseil d\'administration (consejo rector).',
                'example' => '18.484,05 € = 6.696,75 € de frais juridiques + 240,40 € de raccordements + 48,08 € de fournitures + 2.524,25 € de salle des assemblées + 7.212,15 € d\'audits + 1.762,42 € d\'assurances.',
            ],
            'management' => [
                'what' => 'Les honoraires de la société de gestion (gestora) : la gestion de la promotion et le recrutement des associés.',
                'example' => '15.358,89 € = 13.853,89 € de gestion de la promotion + 1.505 € de recrutement des associés.',
            ],
            'loan_costs' => [
                'what' => 'Ce que coûte le prêt hypothécaire pendant la construction : les frais de sa constitution (notaire, registre, frais de dossier, AJD et expertises) et les intérêts de différé (intereses de carencia), ceux que vous payez pendant les travaux.',
                'example' => '8.164,29 € = 6.969,71 € de constitution + 1.194,58 € d\'intérêts de différé.',
            ],
            'credit_costs' => [
                'what' => 'Ce que coûtent les lignes de crédit (pólizas de crédito), si vous en utilisez : leurs intérêts et leurs frais de constitution. Sans ligne de crédit, zéro.',
                'example' => '',
            ],
            'total' => [
                'what' => 'Le coût de toute la promotion : la somme des chapitres ci-dessus.',
                'example' => '322.536,66 € hors IVA et 354.781,50 € IVA comprise.',
            ],
            'loan' => [
                'what' => 'Le montant du prêt hypothécaire : le pourcentage que vous avez saisi dans « Porcentaje del préstamo » (pourcentage du prêt), appliqué au coût total.',
                'example' => '258.029,33 €, soit 80 % du coût total.',
            ],
            'ratio' => [
                'what' => 'Le coût total divisé par ce que coûtent le terrain, les travaux et la viabilisation sans leurs frais. Il indique combien coûte la promotion entière pour chaque euro de terrain et de travaux : ce qui dépasse un, ce sont les coûts indirects, de gestion et financiers.',
                'example' => '322.536,66 ÷ 222.000 = 1,4529 : pour chaque euro de terrain et de travaux, il y a 0,45 € de coûts indirects, de gestion et financiers.',
            ],
        ],
    ],
];
