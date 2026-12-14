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
];
