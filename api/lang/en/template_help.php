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
 * Translated from lang/es/template_help.php: a draft until a human reviews it.
 */

return [
    'calculators' => [
        // Plantilla 1 · Compra del solar (Module 1).
        '1' => [
            'B4' => [
                'what' => 'The autonomous community where the plot is. Each community sets its own rates of ITP and AJD, the taxes on the purchase, so how much you pay depends on it.',
                'example' => 'Nicolás\'s plot is in Alicante: he chooses {B4}.',
            ],
            'B5' => [
                'what' => 'What you agree to pay the seller for the land, excluding taxes and costs. The tax on the purchase and the notary costs are then worked out on this price.',
                'example' => 'Nicolás pays {B5} € for his plot.',
            ],
            'B6' => [
                'what' => 'Who sells to you decides which tax applies to the purchase. If a business or a professional is selling, the purchase carries IVA and, on top of it, AJD: choose SI (yes). If a private individual is selling, there is no IVA and you pay ITP: choose NO.',
                'example' => 'Nicolás is buying from a private individual: he chooses {B6} and pays ITP, not IVA.',
            ],
            'B7' => [
                'what' => 'The square metres the planning rules let you build on the plot, adding up all the storeys. They are called m² of floor area (m² de techo). With them you will know how much the land costs you for each metre you will be able to build.',
                'example' => 'On Nicolás\'s plot it comes to {B7} m² of floor area.',
            ],
            'B8' => [
                'what' => 'Signing the deed before a notary and registering it at the Land Registry costs money. Here you estimate it as a percentage of the price; later you ask the notary for a quote to refine it.',
                'example' => 'Nicolás estimates it at around {B8} of the price, and he asked the notary for a quote to refine it.',
            ],
            'B9' => [
                'what' => 'Other costs of the purchase, in euros. The municipal plusvalía is the town hall\'s tax on how much the value of the land has risen: the seller pays it, unless you and the seller agree otherwise. API is the estate agent: the agent\'s commission goes here if you are the one who pays it.',
                'example' => 'Nicolás enters nothing here: the seller pays the municipal plusvalía.',
            ],
            'B10' => [
                'what' => 'What you spend on checking the plot before you buy it: the legal and planning review (the due diligence), the valuation and the technical studies of the land.',
                'example' => 'Nicolás allows {B10} € for due diligence, valuation and studies.',
            ],
            'B13' => [
                'what' => 'If a business is selling to you, you pay IVA at the general rate on the price. It is not a cost: your company advances it on the day of the purchase and recovers it later in its IVA returns. That is why it does not go into the cost of the plot, but it does go into the money you need that day.',
                'example' => 'Nicolás is buying from a private individual: there is no IVA and this line comes to zero for him.',
            ],
            'B14' => [
                'what' => 'Stamp Duty on documented legal acts (Actos Jurídicos Documentados): the tax on the deed when the purchase carries IVA. It is a percentage of the price, set by each community, and you do not recover it: it is part of the cost of the plot.',
                'example' => 'Nicolás does not pay it: he is buying from a private individual, and his tax is the ITP.',
            ],
            'B15' => [
                'what' => 'Property Transfer Tax (Impuesto sobre Transmisiones Patrimoniales): you pay it when you buy from a private individual, without IVA. It is a percentage of the price, set by each community, and you do not recover it: it is part of the cost of the plot.',
                'example' => 'Nicolás pays the ITP of the Comunitat Valenciana, 9 %: {B15} on the plot\'s {B5} €.',
            ],
            'B16' => [
                'what' => 'The notary and the registry in euros: the price of the plot multiplied by the percentage you estimated above.',
                'example' => 'For Nicolás they come to {B16}: around {B8} of the price.',
            ],
            'B17' => [
                'what' => 'What the plot really costs you: the price plus everything you do not recover (the ITP or the AJD, the notary and the registry, the plusvalía and other costs, the due diligence and the studies). The IVA is not in it, because you recover it. It is the figure you take to your feasibility study.',
                'example' => 'The plot costs Nicolás {B17}: the {B5} € of the price plus the ITP, the notary, the registry and the studies.',
            ],
            'B18' => [
                'what' => 'The money you must have available on signing day: the cost of the plot plus the IVA, if there is any, which you advance even though you recover it later.',
                'example' => 'As Nicolás pays no IVA, he needs the same as the plot costs him: {B17}.',
            ],
            'B19' => [
                'what' => 'What the land costs you for each square metre you can build: the cost of the plot divided by the buildability. It is useful for comparing plots of different sizes.',
                'example' => 'For Nicolás it comes to {B19} of floor area.',
            ],
            'B20' => [
                'what' => 'The percentage of tax the template has applied to your purchase: your community\'s AJD if it carries IVA, or its ITP if it does not. It comes from the «Parámetros legales» (legal parameters) sheet, which CONSTRUYE keeps up to date.',
                'example' => 'For Nicolás the template applies the ITP of the Comunitat Valenciana: 9 %.',
            ],
        ],

        // The professional's «Números gordos del solar» (Module 1).
        'numeros_gordos_solar' => [
            'C4' => [
                'what' => 'The status of the land under the planning rules. «Urbano consolidado» (consolidated urban land) is finished city land, with streets and services, where you can apply for a licence and build. It is a detail for your records: the template does not calculate with it.',
                'example' => 'Nicolás\'s plot is on consolidated urban land, with services.',
            ],
            'C5' => [
                'what' => 'The square metres of land the plot measures (m²s). They are not the ones you can build: those are the m² of floor area, which go below.',
                'example' => 'Nicolás\'s plot measures {C5} m².',
            ],
            'C6' => [
                'what' => 'The square metres of floor area (m²t) you can build for homes, adding up all the storeys. You get them from the zone\'s buildability.',
                'example' => 'With his zone\'s buildability, Nicolás gets {C6} m² of floor area in B+5.',
            ],
            'C7' => [
                'what' => 'If the planning rules also let you build commercial units or offices, enter here how many m² of floor area of that use they give you for each m² of land. If you are only going to build homes, leave it at zero.',
                'example' => 'Nicolás only builds homes: he leaves it at zero.',
            ],
            'C8' => [
                'what' => 'The m² of floor area for homes: it repeats the residential buildability you entered above.',
                'example' => 'For Nicolás, {C6} m² of floor area.',
            ],
            'C9' => [
                'what' => 'The m² of floor area for commercial units or offices: the area of the plot multiplied by the buildability for that use.',
                'example' => 'Nicolás has none: it comes to zero for him.',
            ],
            'C10' => [
                'what' => 'Everything you can build: the floor area for homes plus the floor area for commercial units. The price of the plot, the cost and the sales are worked out on this total.',
                'example' => 'For Nicolás it comes to {C6} m² of floor area in total, all of it for homes.',
            ],
            'C11' => [
                'what' => 'The part of the plot the building can occupy at ground level. It is a detail for your records: the template does not calculate with it.',
                'example' => 'Nicolás leaves the figure from the professional\'s example that the template comes with.',
            ],
            'C12' => [
                'what' => 'How many storeys the building will have. It is written with the ground floor and the storeys above it: «B+5» is ground floor (planta baja) plus five. It is a detail for your records: the template does not calculate with it.',
                'example' => 'Nicolás\'s building is {C12}.',
            ],
            'C13' => [
                'what' => 'What you are going to build with that floor area: how many homes and of what type. It is a detail for your records: the template does not calculate with it.',
                'example' => 'For Nicolás it comes to 18 homes, 2 of them penthouses.',
            ],
            'C14' => [
                'what' => 'What the plot is worth according to these numbers: the total m² of floor area multiplied by the land cost per m² (repercusión) you enter below. It does not include taxes, notary or registry: you refine that with Template 1.',
                'example' => 'For Nicolás the plot comes to {C14}: {C6} m² of floor area at {C15} € each.',
            ],
            'C15' => [
                'what' => 'The land cost per square metre built (repercusión): how much you pay for land for each m² of floor area you can build. It is the usual way of pricing a plot, because a plot is worth what it lets you build.',
                'example' => 'Nicolás puts the land at {C15} € per m² of floor area.',
            ],
            'C16' => [
                'what' => 'What it costs to urbanise, for each m² of floor area: streets, pavements and water, electricity and sewerage networks. If the plot already has streets and services, it is zero.',
                'example' => 'Nicolás\'s plot already has services: he leaves it at zero.',
            ],
            'C17' => [
                'what' => 'What it costs to build each m² of floor area, at today\'s price. It changes with the specification and with the province: ask contractors in your area for it. The cell comes with the price from the professional\'s example, which is from years ago.',
                'example' => 'Nicolás enters {C17} €/m², today\'s price for his upper-mid specification.',
            ],
            'C18' => [
                'what' => 'Everything else the development costs besides the land and the works: licences, design work and other costs, estimated as a percentage of the construction cost.',
                'example' => 'Nicolás puts it at {C18} on top of construction.',
            ],
            'C19' => [
                'what' => 'What each m² of floor area costs you in total: construction with its percentage for licences, design work and other costs, plus urbanisation, plus the land.',
                'example' => 'For Nicolás it adds up construction at {C17} €/m², its {C18} for licences, design work and other costs, and the land at {C15} €.',
            ],
            'C20' => [
                'what' => 'What you want to earn, as a percentage on cost. With it the template works out the price you have to sell at.',
                'example' => 'Nicolás is after a profit of {C20} on cost.',
            ],
            'C21' => [
                'what' => 'The m² built (m²c) of an ordinary home in your development. It is used to go from the price per metre to the price of a home.',
                'example' => 'Nicolás\'s typical home has {C21} m².',
            ],
            'C22' => [
                'what' => 'The price you would have to sell a typical home at, excluding IVA: the price per m² multiplied by the metres of the typical home.',
                'example' => 'For Nicolás it comes to about {C22} for a typical {C21} m² home, excluding IVA.',
            ],
            'C23' => [
                'what' => 'The price per m² you need to sell at to cover the cost and earn your profit: the cost of each m² of floor area plus that percentage. Compare it with what is being sold in the area: if the market does not pay it, the plot\'s numbers do not work.',
                'example' => 'The template tells Nicolás that he needs to sell at {C23}.',
            ],
            'C24' => [
                'what' => 'What you would take in by selling everything, excluding IVA: the price per m² multiplied by the total m² of floor area.',
                'example' => 'For Nicolás it comes to {C24} for the whole development.',
            ],
            'C25' => [
                'what' => 'What you earn: the sales minus the total cost of the development, before tax.',
                'example' => 'For Nicolás, what is left of his {C24} of sales after paying the cost: the {C20} on cost he was after.',
            ],
            'C26' => [
                'what' => 'The profit divided by the sales: how much of each euro you sell is profit. It is not the same as the profit on cost: the same profit gives a lower percentage on sales than on cost.',
                'example' => 'Nicolás is after {C20} on cost; measured on sales, the percentage comes out lower.',
            ],
            'C27' => [
                'what' => 'What it costs to carry out the whole development, land included: the cost of each m² of floor area multiplied by the total m² of floor area.',
                'example' => 'For Nicolás: his {C6} m² of floor area multiplied by what each one costs him, with the land, construction and everything else.',
            ],
        ],

        // Plantilla 2 · Viabilidad rápida y método residual (Module 2).
        '2' => [
            'B4' => [
                'what' => 'The plot\'s autonomous community. The tax on the purchase of the land comes from it: the ITP or the AJD, which each community sets.',
                'example' => 'Nicolás enters {B4}.',
            ],
            'B5' => [
                'what' => 'If a business is selling you the plot, the purchase carries IVA and you pay AJD: choose SI (yes). If a private individual is selling it to you, it carries no IVA and you pay ITP: choose NO. The template applies your community\'s rate.',
                'example' => 'Nicolás chooses {B5}: his plot carries no IVA, because a private individual is selling.',
            ],
            'B6' => [
                'what' => 'The m² built that you are going to sell in total. You get them from the architect\'s fit study. The sales and the cost of the works are worked out on them.',
                'example' => 'The fit study by Nicolás\'s architect gives {B6} m² built.',
            ],
            'B7' => [
                'what' => 'How many homes the development has. Here it is only used to work out the average price of each one.',
                'example' => 'Nicolás is building {B7} homes.',
            ],
            'B8' => [
                'what' => 'What you are going to sell each m² built for, excluding IVA. You do not decide it by guesswork: it comes from your market study, looking at what the developments in your area are selling at.',
                'example' => 'Nicolás\'s market study gives him {B8} € per m² built, excluding IVA.',
            ],
            'B9' => [
                'what' => 'What the contractor charges you for each m² built. It changes with the specification and with the province: ask contractors in your area for prices.',
                'example' => 'Two local contractors quote Nicolás {B9} €/m², for an upper-mid specification.',
            ],
            'B10' => [
                'what' => 'What it costs, in euros, to urbanise whatever the plot still lacks and to connect the building to the water, electricity, gas, sewerage and telecoms networks. It is easy to forget.',
                'example' => 'Nicolás allows {B10} € for external works and utility connections. He did not forget them: leaving them out is one of the typical mistakes.',
            ],
            'B11' => [
                'what' => 'What the technical team charges for the designs and for directing the works: architect, technical architect and engineers. It is estimated as a percentage of the construction cost.',
                'example' => 'Nicolás leaves the {B11} of construction that the template comes with.',
            ],
            'B12' => [
                'what' => 'What you pay the town hall for building: the licence fee and the ICIO, the tax on construction works. The exact rate is in your municipality\'s tax by-law: ask for it.',
                'example' => 'With his town hall\'s by-law in front of him, Nicolás leaves it at {B12} of construction.',
            ],
            'B13' => [
                'what' => 'The insurance for the works, the technical control body (OCT) that reviews the design and the works for the insurer, and the quality control of what is built. It is estimated as a percentage of construction.',
                'example' => 'Nicolás puts it at {B13} of construction.',
            ],
            'B14' => [
                'what' => 'What it costs to sell: the commission of whoever does the selling, the advertising and the sales office. It is estimated as a percentage of sales.',
                'example' => 'Nicolás puts it at {B14} of sales.',
            ],
            'B15' => [
                'what' => 'What the bank\'s money costs you: the interest, the fees and the costs of the development loan. Here it is a first estimate on sales; it is refined with Template 3.',
                'example' => 'Nicolás enters {B15} of sales, and he will refine it with the bank.',
            ],
            'B16' => [
                'what' => 'What it costs to keep your company running while the development lasts: salaries, office and advisory firm.',
                'example' => 'Nicolás puts it at {B16} of sales.',
            ],
            'B17' => [
                'what' => 'What you want to earn, as a percentage of sales and before tax. With it the template works out the most you can pay for the plot. The course sets a minimum: below it, the risk is not worth it.',
                'example' => 'Nicolás is after a margin of {B17} of sales.',
            ],
            'B18' => [
                'what' => 'What the owner is asking for the plot, excluding taxes. The template compares it with the maximum price your target margin lets you pay.',
                'example' => 'The owner is asking Nicolás for {B18} €.',
            ],
            'B21' => [
                'what' => 'Everything you take in if you sell all the homes, excluding IVA: the m² built multiplied by the sale price per m².',
                'example' => 'For Nicolás it comes to sales of {B21}.',
            ],
            'B22' => [
                'what' => 'What the works cost: the m² built multiplied by the construction cost per m².',
                'example' => 'For Nicolás the works come to {B22}, at {B9} €/m².',
            ],
            'B23' => [
                'what' => 'The professional fees in euros: the construction cost multiplied by the percentage you entered above.',
                'example' => 'For Nicolás, {B23}: {B11} of construction.',
            ],
            'B24' => [
                'what' => 'The licences, the ICIO and the fees in euros: the construction cost multiplied by their percentage.',
                'example' => 'For Nicolás, {B24}: {B12} of construction.',
            ],
            'B25' => [
                'what' => 'The insurance, the OCT, the quality control and others in euros: the construction cost multiplied by their percentage.',
                'example' => 'For Nicolás, {B25}: {B13} of construction.',
            ],
            'B26' => [
                'what' => 'The amount for external works and utility connections that you entered above, as it is.',
                'example' => 'For Nicolás, {B26}.',
            ],
            'B27' => [
                'what' => 'What it costs to sell, in euros: the sales multiplied by the percentage for sales and marketing.',
                'example' => 'For Nicolás, {B27}: {B14} of sales.',
            ],
            'B28' => [
                'what' => 'The finance costs in euros: the sales multiplied by their percentage.',
                'example' => 'For Nicolás, {B28}: {B15} of sales.',
            ],
            'B29' => [
                'what' => 'The overheads in euros: the sales multiplied by their percentage.',
                'example' => 'For Nicolás, {B29}: {B16} of sales.',
            ],
            'B30' => [
                'what' => 'The sum of everything above: what the development costs without counting the plot. It is what the residual method subtracts from the sales.',
                'example' => 'For Nicolás they add up to {B30} of costs excluding land.',
            ],
            'B31' => [
                'what' => 'The percentage of tax the purchase of the plot will pay: your community\'s AJD if it carries IVA, or its ITP if it does not. It comes from the «Parámetros legales» (legal parameters) sheet.',
                'example' => 'For Nicolás the template applies his ITP of 9 %.',
            ],
            'B32' => [
                'what' => 'The most you can pay for the plot and still earn your target margin. It is the residual method: from the sales you take away the costs excluding land and the profit you are after, and what is left is what you can pay for the plot, with its tax. If they ask you for more, negotiate or do not buy.',
                'example' => 'For Nicolás it comes to {B32}. The owner is asking {B18} €.',
            ],
            'B33' => [
                'what' => 'What the plot costs you if you pay the asking price: that price plus the ITP or the AJD. It does not include notary or registry: you refine that with Template 1.',
                'example' => 'For Nicolás, {B33}: the plot with its ITP of 9 %.',
            ],
            'B34' => [
                'what' => 'Everything the development costs: the costs excluding land plus the plot with its tax. It is the figure you will take to the bank and to Template 3.',
                'example' => 'For Nicolás it comes to a total cost of {B34}.',
            ],
            'B35' => [
                'what' => 'What you earn: the sales minus the total cost, before corporate income tax (Impuesto sobre Sociedades).',
                'example' => 'For Nicolás, {B35}.',
            ],
            'B36' => [
                'what' => 'The profit divided by the sales: how much of each euro you sell is profit. It is the number you use to decide whether the development is worth it.',
                'example' => 'For Nicolás it comes to {B36}: it clears the 15 % minimum comfortably.',
            ],
            'B37' => [
                'what' => 'SÍ (yes) when the asking price of the plot is not above the maximum price by the residual method; NO when it is above it. With a NO, at that price you do not reach your target margin.',
                'example' => 'Nicolás gets SÍ: the residual method lets him pay up to {B32} and the owner is asking {B18} €.',
            ],
            'B38' => [
                'what' => 'What you pay for land for each m² built: the asking price of the plot divided by the buildability.',
                'example' => 'Nicolás pays a land cost (repercusión) of 45 € per m² built.',
            ],
            'B39' => [
                'what' => 'What each home is worth on average, excluding IVA: the sales divided by the number of homes. Compare it with what your buyer can pay.',
                'example' => 'For Nicolás it comes to an average price of {B39} excluding IVA.',
            ],
            'B40' => [
                'what' => 'The same average price with the IVA on new homes: what the buyer really pays.',
                'example' => 'For Nicolás, {B40} including 10 % IVA.',
            ],
        ],

        // Plantilla 3 · Préstamo promotor (Module 5).
        '3' => [
            'B4' => [
                'what' => 'Everything the development costs, plot included. You bring it from Template 2. The bank lends a percentage of this cost.',
                'example' => 'Nicolás starts from the total cost in his Template 2: {B4} €.',
            ],
            'B5' => [
                'what' => 'The part of the cost the bank lends you. You put in the rest: that is your equity.',
                'example' => 'The bank finances {B5} for Nicolás.',
            ],
            'B6' => [
                'what' => 'What the bank charges you each year, as a percentage, for the money you have already drawn down. It comes from the bank\'s offer.',
                'example' => 'Nicolás\'s loan carries interest at {B6} a year.',
            ],
            'B7' => [
                'what' => 'What the bank charges, once only, for opening the loan: a percentage of the amount lent.',
                'example' => 'Nicolás is charged an arrangement fee of {B7}.',
            ],
            'B8' => [
                'what' => 'How long the works last. The bank does not hand you the loan all at once: you draw it down with each construction valuation, and you only pay interest on what you have already drawn down.',
                'example' => 'Nicolás\'s works last {B8} months, during which he draws down against construction valuations.',
            ],
            'B9' => [
                'what' => 'The time that passes between finishing the works and signing the deeds with the buyers. In those months you already owe the whole loan and you pay interest on all of it.',
                'example' => 'Nicolás allows {B9} more months until the sale deeds.',
            ],
            'B10' => [
                'what' => 'What the bank\'s valuation company charges: the valuation of the development and the check on the progress of the works before each drawdown of the loan.',
                'example' => 'For valuation, notary and registry together, Nicolás allows {B21}.',
            ],
            'B11' => [
                'what' => 'The development loan is a mortgage: it is signed before a notary and registered at the Land Registry. The cost of the two things goes here.',
                'example' => 'For valuation, notary and registry together, Nicolás allows {B21}.',
            ],
            'B12' => [
                'what' => 'A mortgage does not secure only the money lent, but also its interest and costs: that is why it is registered for more than the loan. Here you enter how many times the loan. The template only uses it to work out the AJD on the loan, further down.',
                'example' => 'Nicolás leaves the value the template comes with.',
            ],
            'B15' => [
                'what' => 'What the bank lends you: the total cost multiplied by the percentage it finances.',
                'example' => 'For Nicolás, {B15}: {B5} of his cost.',
            ],
            'B16' => [
                'what' => 'What you have to put in yourself: the total cost minus the loan. The plot you have already paid for counts as equity.',
                'example' => 'Nicolás puts in {B16}, 30 %; the plot, already paid for, counts towards it.',
            ],
            'B17' => [
                'what' => 'The arrangement fee in euros: the amount of the loan multiplied by its percentage.',
                'example' => 'For Nicolás, {B17}.',
            ],
            'B18' => [
                'what' => 'The interest you pay while you build. As the loan is drawn down little by little, on average you owe half of it: the template works out the interest on half the loan over the months of works. It is an approximation.',
                'example' => 'For Nicolás, {B18} over his {B8} months of works.',
            ],
            'B19' => [
                'what' => 'The interest from the end of the works until the deeds. By then you owe the whole loan: the interest is worked out on the full amount.',
                'example' => 'For Nicolás, {B19} over those {B9} months.',
            ],
            'B20' => [
                'what' => 'The tax on the loan deed, when it falls to the developer to pay it. The rate comes from the «Parámetros legales» (legal parameters) sheet; the template\'s note says who pays it today.',
                'example' => 'For Nicolás this line comes to zero.',
            ],
            'B21' => [
                'what' => 'The sum of the valuation and the construction valuations, plus the notary and the registry for the loan.',
                'example' => 'For Nicolás, {B21}.',
            ],
            'B22' => [
                'what' => 'Everything the loan costs you: the arrangement fee, the interest during the works and the interest while you wait for the deeds, the AJD if there is any, and the valuation, the notary and the registry.',
                'example' => 'For Nicolás, {B22}: a little less than the 165.407,45 € he had put in Template 2.',
            ],
            'B23' => [
                'what' => 'The finance cost as a percentage of the total cost: how much more expensive financing makes the development. Compare it with what you estimated in Template 2.',
                'example' => 'For Nicolás, around {B23} of the cost.',
            ],
            'B24' => [
                'what' => 'The IVA on those invoices. It is not a cost: your company pays it and recovers it later in its IVA returns.',
                'example' => 'Nicolás pays it with the invoices for the valuation, the notary and the registry, and recovers it later.',
            ],
        ],

        // Plantilla 4 · Control de costes de obra (Module 7).
        '4' => [
            'A4' => [
                'what' => 'The parts the budget for the works is divided into: earthworks, foundations, structure… Keeping the cost by chapter tells you where it deviates. The twelve the template comes with are an example: replace them with the ones in your contract.',
                'example' => 'Nicolás uses the chapters of the budget in his turnkey contract.',
            ],
            'B4' => [
                'what' => 'What you have signed with the contractor for each chapter. It is the reference: everything else is compared with this column.',
                'example' => 'Nicolás\'s budget adds up to {B17}.',
            ],
            'C4' => [
                'what' => 'What has already been done and certified in each chapter since the works began. Every month the director of works execution measures the work done and certifies it; «a origen» (to date) means that you add up all the monthly valuations, not just this month\'s.',
                'example' => 'Halfway through the works, Nicolás has {C17} certified to date.',
            ],
            'D4' => [
                'what' => 'What you think today each chapter will end up costing when the works are finished: the budget plus the variations and the overruns you already know about. Update this forecast every month.',
                'example' => 'Nicolás\'s forecast of final cost comes to {D17}.',
            ],
            'E4' => [
                'what' => 'What is still to be certified in each chapter: the final forecast minus what has been certified to date. It is the work you still have to pay for.',
                'example' => 'For Nicolás: the {D17} of his final forecast minus the {C17} already certified.',
            ],
            'F4' => [
                'what' => 'How far each chapter moves away from what was contracted: the final forecast minus the budget. When it is positive, it costs more than what you signed.',
                'example' => 'For Nicolás the works come to {F17} more than contracted; the heaviest item, the finishes: {F12} more.',
            ],
            'G4' => [
                'what' => 'The same deviation as a percentage of the chapter\'s budget: it tells you whether it is large or small for the weight that chapter carries.',
                'example' => 'Across the whole works, it comes to {G17} for Nicolás.',
            ],
            'B17' => [
                'what' => 'The sum of the chapters in each column: the budget for the whole works, what has been certified so far, the final forecast, what is outstanding and the total deviation.',
                'example' => 'Nicolás: budget, {B17}; certified to date, {C17}; final forecast, {D17}.',
            ],
            'B19' => [
                'what' => 'The part of each valuation that you do not pay the contractor yet: you keep it as a guarantee that it will put the defects right, and you return it when the period set in the contract has passed.',
                'example' => 'Nicolás\'s contract retains {B19}, which he will not return until one year after acceptance of the works.',
            ],
            'B20' => [
                'what' => 'What you have retained from the contractor so far: the amount certified to date multiplied by the retention percentage.',
                'example' => 'Nicolás has retained {B20} so far.',
            ],
            'B21' => [
                'what' => 'The IVA on the construction valuations. You pay it to the contractor with each valuation and your company recovers it later: it is not a cost of the works.',
                'example' => 'Nicolás pays it with each valuation: it is included in the {B24} he has to pay so far.',
            ],
            'B22' => [
                'what' => 'How much of the works you have done so far: the amount certified to date divided by the final forecast.',
                'example' => 'Nicolás has {B22} of the works carried out.',
            ],
            'B23' => [
                'what' => 'The deviation of the whole works as a percentage: how far the final forecast moves away from the contracted budget. If it does not fit within your contingency reserve, you have to act.',
                'example' => 'For Nicolás it comes to {G17}: it fits within his contingency reserve, but he does not let it slide.',
            ],
            'B24' => [
                'what' => 'What you have to pay the contractor for what has been certified so far: the certified amount plus its IVA, minus what you retain as a guarantee.',
                'example' => 'For Nicolás, {B24}.',
            ],
        ],

        // Plantilla 5 · Plan de ventas y cobros (Module 8).
        '5' => [
            'B4' => [
                'what' => 'How many homes you sell in the development.',
                'example' => 'Nicolás sells {B4} homes.',
            ],
            'B5' => [
                'what' => 'What each home is worth on average, excluding IVA. You bring it from your feasibility study (Template 2).',
                'example' => 'Nicolás\'s homes come to an average of {B5} €, excluding IVA.',
            ],
            'B6' => [
                'what' => 'The first money the buyer hands you, so that you hold the home for them until the private contract is signed. It is later deducted from what they pay on the contract.',
                'example' => 'Nicolás asks for a reservation of {B6} €.',
            ],
            'B7' => [
                'what' => 'The part of the price the buyer pays on signing the private sale contract, when the home is still under construction.',
                'example' => 'Nicolás collects {B7} of the price on the private contract.',
            ],
            'B8' => [
                'what' => 'The part of the price the buyer pays in monthly instalments while the works last.',
                'example' => 'Nicolás defers another {B8} during the works.',
            ],
            'B9' => [
                'what' => 'How many monthly instalments the deferred part is spread over.',
                'example' => 'Nicolás spreads it over {B9} instalments.',
            ],
            'B10' => [
                'what' => 'Your pace of sales: how many homes you expect to sell each month. It depends on what the market in your area absorbs.',
                'example' => 'Nicolás is counting on a pace of {B10} homes a month.',
            ],
            'B13' => [
                'what' => 'What the buyer really pays for a home: the average price plus the IVA on new homes.',
                'example' => 'Nicolás\'s homes: {B13} with IVA.',
            ],
            'B14' => [
                'what' => 'The reservation you entered above: the first thing you collect on each home.',
                'example' => 'Nicolás collects a reservation of {B6} €.',
            ],
            'B15' => [
                'what' => 'What the buyer pays on signing the private contract: the contract\'s percentage of the price, with IVA, minus the reservation they have already paid.',
                'example' => 'For Nicolás, {B15} with IVA, after deducting the reservation.',
            ],
            'B16' => [
                'what' => 'What the buyer pays each month while the home is being built: the deferred part, with IVA, spread over the months you entered.',
                'example' => 'For Nicolás it comes to {B9} instalments of {B16}.',
            ],
            'B17' => [
                'what' => 'What is left to pay on the day of the deed, when you hand over the home: the price with IVA minus everything collected before.',
                'example' => 'For Nicolás, {B17}: the remaining 80 %.',
            ],
            'B18' => [
                'what' => 'Everything the buyer pays you in advance before receiving the home: the reservation, the contract payment and the instalments. These are the advance payments, and you have to guarantee them with a bank guarantee or insurance.',
                'example' => 'Nicolás collects {B18} per home before handover.',
            ],
            'B21' => [
                'what' => 'What you take in for all the homes, excluding IVA: the number of homes multiplied by the average price.',
                'example' => 'For Nicolás: {B4} homes at an average of {B5} €.',
            ],
            'B22' => [
                'what' => 'The IVA you charge the buyers with each payment. It is not yours: you declare it and pay it to the Tax Agency, after subtracting the IVA you have paid yourself.',
                'example' => 'For the whole of Nicolás\'s development: {B22}.',
            ],
            'B23' => [
                'what' => 'What the buyers pay in total: the sales plus their IVA.',
                'example' => 'For Nicolás: {B4} homes at {B13} each, with IVA.',
            ],
            'B24' => [
                'what' => 'What you will have collected from all the buyers before handover: it is the amount your bank guarantee or your insurance has to cover.',
                'example' => 'Nicolás has to guarantee {B24} of advance payments; he does so with his bank\'s guarantees.',
            ],
            'B25' => [
                'what' => 'How long it takes you to sell everything at your pace: the number of homes divided by those you sell each month.',
                'example' => 'For Nicolás it comes to {B25} months to sell everything.',
            ],
            'B26' => [
                'what' => 'What part of the total price you collect before handover: the advance payments divided by the sales with IVA.',
                'example' => 'Nicolás has 80 % left for the deed: he collects the rest beforehand.',
            ],
        ],
    ],
];
