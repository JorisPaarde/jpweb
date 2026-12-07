# JPWebcreation – Context voor AI-agents

Lees dit document volledig voordat je wijzigingen maakt aan positionering,
websiteteksten, projectbeschrijvingen of diensten.

Gebruik deze context als inhoudelijk uitgangspunt. Verzin geen feiten,
resultaten, klantreacties, diensten of claims die hier of elders in de
repository niet zijn onderbouwd.

## Over JPWebcreation

JPWebcreation is het eenmansbedrijf van softwareontwikkelaar Joris
Paardekooper.

Joris analyseert, ontwerpt en bouwt de oplossingen zelf. AI-agents kunnen hem
ondersteunen bij afgebakende ontwikkeltaken, maar Joris maakt de keuzes,
controleert het werk en blijft verantwoordelijk voor het resultaat.

JPWebcreation is geen traditioneel webbureau. Joris verkoopt geen website of AI
als doel op zich. Hij helpt bedrijfsproblemen oplossen.

Techniek is nooit het vertrekpunt. De dagelijkse werkwijze van de organisatie
is dat wel.

Een website, webshop, koppeling, online tool of AI-toepassing is een mogelijk
middel. Welke vorm past, wordt pas bepaald nadat het probleem duidelijk is.

Joris kiest liever een eenvoudige oplossing die jarenlang werkt dan een grote
oplossing met veel functies. Als iets niet nodig is, adviseert hij ook om het
niet te bouwen.

Na de livegang blijft Joris betrokken. Beheer, aanpassingen en doorontwikkeling
horen bij zijn manier van werken.

## Hoe Joris werkt

Een gemiddeld webbureau vraagt:

> Welke website wil je?

Joris vraagt:

> Laat eens zien hoe jullie werken.

Hij brengt eerst in kaart:

- hoe aanvragen binnenkomen;
- hoe medewerkers werken;
- waar informatie blijft hangen;
- waar dubbel werk ontstaat;
- waar fouten ontstaan;
- waar systemen niet samenwerken;
- waar mensen iedere week dezelfde handelingen opnieuw uitvoeren.

Pas daarna bepaalt hij welke oplossing nodig is, wat direct moet werken en wat
kan wachten.

## Centrale gedachte

Deze gedachte moet door de hele website voelbaar zijn:

> Laat niet zien welke oplossing je zoekt. Laat zien hoe je werkt.

Bezoekers hoeven niet vooraf te weten welke techniek nodig is. Teksten beginnen
daarom bij het werk, de gebruiker of het knelpunt — niet bij WordPress, AI,
maatwerk of een andere technische vorm.

## Projectcontext

### Mike's Pianoshow

De oorspronkelijke vraag was niet simpelweg om een website te bouwen. Het
bedrijf groeide en de oplossing groeide mee.

Eerst kwam er een duidelijke website voor boekingsaanvragen. Later volgde een
maatwerk planningapp voor boekingen, artiesten, beschikbaarheid en reacties.

Gebruik deze case als bewijs dat een oplossing klein kan beginnen en later kan
worden uitgebreid wanneer het werk daarom vraagt.

### Haveka Installatie

De uitdaging was niet een nieuwe website, maar onvolledige offerteaanvragen.

Daarom werd een maatwerk offertemodule gebouwd. Klanten vullen daarin stap voor
stap de informatie in die Haveka nodig heeft voor de juiste samenstelling,
prijs en installatie.

Gebruik deze case als bewijs dat de oplossing uit het aanvraagproces is
afgeleid.

### Supper Services

Dit is niet alleen een webshop. De webshop ondersteunt onderdelen van de
dagelijkse operatie, waaronder:

- betalingen;
- levermomenten;
- klantlogica;
- orderverwerking;
- maatwerkprocessen.

De techniek volgt hier de interne werkwijze. Joris blijft betrokken bij beheer,
foutopsporing en doorontwikkeling.

### Supper omzetdashboard

Apart van de WooCommerce-webshop. Login-gated PHP-dashboard (Supper Finance
Metrics) op AFAS Profit-factuurregels: omzet als som van `Regelbedrag` (EUR),
alleen administratie SUPPER B.V. Schermen: Overzicht, Hotels, Producten,
Grootboek, Inzichten. Nachtelijke AFAS-sync; geen Excel-terugval in de UI.
Feiten alleen uit feiten.md / de supper-dashboard-repo. Bouwduur: eerste
commit 18 september 2026 tot v1.0.82 op 27 oktober 2026 (39 dagen). Screenshots
op de casepagina: alleen voorbeelddata (generieke hotels), nooit
productiedata. Geen klikbare link naar het live dashboard. Case-URL:
`/projecten/supper-omzetdashboard/`.

Gebruik deze case als bewijs van een maatwerk financieel dashboard dat Excel
op AFAS-exports vervangt. Niet verwarren met het webshop-beheer.

Schrijfwijze (besluit Joris, 18 november 2026): de case moet een lezer laten
denken "dit kan hij maken, dat zou voor mij handig zijn". Begin bij het
werk zonder dashboard (Excel op exports) en beschrijf wat Supper nu kan
zien en vragen. Geen technische opsomming: geen stack, connectornamen,
versienummers, commit- of PR-aantallen, schermopbouw of veldnamen op de
casepagina of de homepagekaart. Techniek alleen als het de lezer iets
geruststelt (alleen-lezen in AFAS, eigen login, melding bij mislukte update).
Kern van de case (Joris, 18 november 2026): inzicht krijgen in je cijfers en
daar acties uit halen. Supper had de cijfers wel, maar moest ze in Excel
opzoeken; nu toont het dashboard direct de KPI's en wijst het aan wat opvalt,
met suggesties voor actie. Schrijf voor lezers die meer grip op hun cijfers
zoeken. De hotel-signalen ("Aandacht nodig", al een tijd niet besteld) zijn
een voorbeeld, niet de kern; maak de pagina of de afsluiter niet zo specifiek.
Het wegvallen van handmatige exports is bijzaak.

### Gratis planten

Communityplatform voor gratis stekjes, planten en zaden delen in Nederland en
België. Doel: mensen in de buurt met elkaar in contact brengen en meer groen
in de wereld. Joris bouwde en lanceerde het platform (accounts, aanbod,
deelplekkenkaart, stadspagina’s, stektips) en pakte daarna verkeer en
conversie aan: stadspagina’s, kaart, België, Facebook-posts met UTM,
trechtermeting en snelle releases. Live: https://gratisplanten.nl

Cijfers alleen uit het GP-dashboard en de repo-historie (facts.md, gemeten
9 november 2026). Geen Search Console. Sterkste dashboardcijfers: 153 → 1.527
pageviews in zes dagen (≈10×); 9.038 pageviews in 30 okt–9 nov; 6.505 in week
2–8 nov; 38 aanmeldingen sinds 29 okt. Repo: 71 releases live in 9 dagen.
Stadspagina’s op prod: 100 (sitemap gratisplanten.nl, 9 nov 2026),
waarvan 53 automatisch — één bron in `#gp-case-metrics` op de casepagina.
Deelplekken: geen vast aantal noemen (wijzigt steeds); formuleer als
steeds meer deelplekken in Nederland en België, elke week komen er nieuwe bij.
Heel België sinds 31 okt. Geen persoutreach, post-performance of
feature-attributie zonder bron. Geen oorzaak-gevolg claimen («daarna», niet
«daardoor»). Instagram niet noemen tot bevestigd.

Gebruik deze case als bewijs van een communityplatform met leden én hoe je
na livegang verkeer en aanmeldingen gericht laat groeien.

Aanvulling Joris (9 november 2026): Gratis planten is zijn eigen zijproject.
De case moet laten zien dat hij snel een compleet ledenplatform met dashboard
bouwde én de groei uitwerkte, voor klanten die meer willen dan een website
waar niemand komt. Buiten de repo (door Joris bevestigd): met AI-agents (o.a.
Grok Bot) een flow opgezet voor social-mediaposts die in verschillende
Facebookgroepen zijn gedeeld; mailinglijsten opgebouwd; onderzoek gedaan naar
welke organisaties te benaderen voor snel bereik. In de repo: feedbackknop
vanaf het begin, badges (gamification), printbare posters/flyers met QR,
deelberichten en deelknoppen, doelgroeppagina’s. Media: Positief nieuws,
9 november 2026 (data/in-de-media.json in de gratis-stekjes-repo).

### EC EEns

De uitdaging was niet alleen een nieuwe website, maar een beheerbare
contentstructuur voor veel verschillende soorten informatie.

Daarom zijn custom fields, vaste contentstructuren en vaste kleurstructuren
gebruikt. De achterkant is ontworpen voor beheerders én de voorkant voor
bezoekers.

Een artikel kan bijvoorbeeld met één instelling op de homepage worden
uitgelicht, zonder handmatig pagina's aan te passen.

Gebruik deze case als bewijs dat beheer onderdeel is van de oplossing en niet
pas na de bouw wordt bedacht.

## AI

AI is geen product en geen standaardantwoord. Het is één van de mogelijke
middelen.

Joris gebruikt AI alleen wanneer het aantoonbaar iets toevoegt aan een concrete
taak. Als vaste logica, een bestaande functie of een eenvoudiger oplossing
beter past, wordt geen AI ingezet.

Joris heeft ervaring met:

- AI-workshops voor organisaties;
- AI-assisted softwareontwikkeling;
- een omvangrijk AI-softwareproject.

Voor Jobo de Bouwers verzorgde Joris een AI-workshop/training over toepassingen
in de bouw- en AEC-sector. Het programma behandelde onder meer Microsoft Copilot
in Word en Outlook, ChatGPT in de dagelijkse praktijk, administratieve
processen, calculatie, projectvoorbereiding en communicatie. Daarbij zijn ook
voorbeelden rond Scansys en Exact AEC gebruikt.

Gebruik dit alleen als bewijs van ervaring. Maak AI niet groter dan de vraag en
gebruik nooit vertrouwelijke project- of klantinformatie.

## Tone of voice

Schrijf rustig, direct en praktisch.

Gebruik:

- concrete situaties;
- begrijpelijke woorden;
- korte uitleg;
- aantoonbare projectdetails;
- `ik` wanneer Joris spreekt;
- `we` alleen wanneer Joris en de klant samen iets doen.

Vermijd:

- marketingtaal;
- hype;
- grootspraak;
- buzzwords;
- algemene voordeelclaims zonder bewijs;
- spreken over Joris als `iemand` of `de ontwikkelaar` in tekst die vanuit hemzelf is geschreven;
- doen alsof JPWebcreation uit meerdere medewerkers bestaat.

## Controle voor contentwijzigingen

Controleer voor iedere gewijzigde sectie:

1. Begint de tekst bij het werk of probleem in plaats van bij techniek?
2. Is duidelijk waarom een bepaalde keuze is gemaakt?
3. Wordt ook zichtbaar wat bewust niet wordt gebouwd?
4. Blijft de eenvoudigste passende oplossing een reële uitkomst?
5. Is duidelijk dat Joris zelf analyseert, ontwerpt en bouwt?
6. Is AI alleen een hulpmiddel waar dat echt past?
7. Blijft Joris na livegang aanspreekbaar?
8. Klopt het perspectief overal: `ik` voor Joris en `we` alleen voor Joris plus klant?
9. Voegt de sectie nieuwe informatie toe in plaats van een eerdere boodschap te herhalen?
10. Zijn alle feiten en resultaten aantoonbaar vanuit de repository of aangeleverde context?

## Feitelijke claims en redactie (5 september 2026)

- Supper Services betreft beheer en doorontwikkeling van een bestaande
  WooCommerce-webshop. Beschrijf dit nergens als een migratie van tickets of
  spreadsheets; ook niet in blogs of social posts.
- Maak bij Digitale Opname onderscheid tussen aangeleverde gegevens en de
  technische beoordeling door de installateur. Beloof geen foutloze dossiers,
  offertes op dezelfde dag of het verdwijnen van alle bezoeken en telefoontjes.
- Benoem rekenvoorbeelden met hun aannames. Tijdsbesteding is geen gemeten
  besparing en de geldwaarde van uren is geen extra omzet.
- Vergelijk alternatieven eerlijk. Een formulier, WhatsApp of bestaande software
  kan voldoen. Verzin geen prijzen, implementatietijden of ontbrekende functies
  van andere aanbieders.
- Onderbouw vertrouwen met werkwijze, echte projectdetails en bestaande
  klantreacties. Voeg geen garanties, resultaten of klantnamen toe om een
  marketingprincipe te illustreren.
- SEO: onderscheid actuele Search Console-metingen van historische context en
  redactionele zoekwoordkeuzes. Noem een zoekterm alleen een bestaande kans op
  basis van meetgegevens met een duidelijke periode.

## Positionering websites (besluit Joris, 9 november 2026)

Het platform is geen hoofdbelofte: de klant moet iets krijgen wat voor hem
werkt. Standaard bouwt Joris de site zelf (custom): makkelijker te
onderhouden, sneller en beter vindbaar in Google. WordPress (Elementor of
Bricks) en Squarespace blijven opties wanneer dat beter bij de klant past.
Haal Squarespace niet weg waar het als optie staat; herschrijf alleen waar
een platform de hoofdbelofte is.

Kernzin (letterlijk of dichtbij gebruiken):

> Het platform maakt mij niet zoveel uit: je moet iets krijgen wat voor jou
> werkt. Standaard bouw ik je site zelf, omdat die makkelijker te onderhouden
> is, sneller is en beter scoort in Google. Werk je liever in WordPress
> (Elementor of Bricks) of Squarespace? Dan kan dat ook.

Focus van het aanbod: bestaande sites vernieuwen voor klein mkb, en na
oplevering helpen zodat de site klanten en groei oplevert. Begin teksten bij
het werk of knelpunt; noem techniek pas als het de keuze uitlegt.

## Opbouw van de site (besluit Joris, 5 september 2026)

De homepage begeleidt de bezoeker van aanbod naar passend voorbeeld en daarna
naar samenwerking, aanpak, kosten en contact. Projecten staan direct bij de
dienst die ze illustreren, niet als een los portfolio tussen andere blokken.

- Websites/webshops: EC EEns, Mike's Pianoshow, Synk by Jeanette en Gratis planten; compacte links naar Archipel en Wildfloweroffice.
- Bestaande website verbeteren: Supper Services.
- Tools en koppelingen: Haveka en Supper omzetdashboard; links naar Digitale Opname en AI.

Elke sectie beantwoordt een nieuwe vraag. Voeg geen losse SEO-, probleem- of
voordelenblokken toe die eerdere uitleg herhalen. Zoektermen passen in de
dienstuitleg. Reviews ondersteunen een relevante keuze en staan niet tussen
contactintroductie en formulier.

Dienstpagina's leggen aanbod en werking uit met het voorbeeld bij de bijbehorende
uitleg. Cases verwijzen terug naar de relevante dienst. De blog is voor uitleg,
niet een tweede portfolio. Navigatie en vervolgacties volgen die structuur.

Joris heeft de algemene vanafprijzen van €3.500 en €7.500 opnieuw als niet
passend gecorrigeerd. Niet als standaardminimum terugzetten. Historische
klantoffertes zijn geen algemene prijslijst. Beschrijf hoe de offerte wordt
opgebouwd totdat er nieuwe expliciete algemene tarieven zijn vastgesteld.

## Review bij EC EEns (6 september 2026)

Joris bevestigt dat hij met Claudia aan EC EEns heeft samengewerkt. Haar nieuwe
Google-review is geplaatst onder de naam C D. Joris noemt haar Claudia in zijn
openbare reactie. Bron: https://maps.app.goo.gl/pmMPUodQGxB1SxX6A

Op de homepage direct bij EC EEns en op de projectpagina staat een letterlijk
fragment met een gemarkeerde weglating en een link naar de volledige review.
Schrijf haar geen specifieke functie toe. Het eerdere citaat van Eric ging over
Energie Verbonden en is op de EC EEns-pagina vervangen door Claudia's review.

## Landingspagina installatiebedrijven (besluit Joris, 16 november 2026)

`/website-installatiebedrijf/` is de landingspagina voor een Google Ads-campagne
gericht op de gevestigde vakman met een verouderde site: een installateur of
lokaal dienstbedrijf in de regio Haarlem waar de eigenaar zelf beslist. Hij wil
meer aanvragen uit zijn eigen regio, één vast aanspreekpunt en vooraf weten wat
het kost.

De pagina is indexeerbaar en staat in de sitemap. Het menu bevat alleen ankers
binnen de pagina. Het formulier gebruikt `return_to=/website-installatiebedrijf/`
en krijgt een eigen onderwerpregel in de mail.

Interne links naar de pagina: op de homepage in de alinea over vernieuwen en
als compacte link onder de websitevoorbeelden, op de Haveka-casepagina en op
Digitale Opname. Bewust niet in het hoofdmenu.

Joris heeft bevestigd dat Heatcare en Elderenbos als klant genoemd mogen
worden. Noem alleen de namen; verzin geen projectdetails of resultaten.

Voor Elderenbos Installatietechniek bouwde Joris nuaircolatenplaatsen.nl
(airco-installateur, offerte- en afspraakformulier). Die site mag als voorbeeld
worden genoemd en gelinkt (bevestigd door Joris, 16 november 2026).

## Case Elderenbos Installatietechniek (aangeleverd door Joris, 17 november 2026)

Casepagina: `/projecten/nu-airco-laten-plaatsen/`. Aantoonbare feiten:

- Jamie (Elderenbos Installatietechniek) wilde een website om klanten aan te
  trekken voor airco-installaties. Hoe hij zijn vraag zelf formuleerde is niet
  bekend; verzin geen citaat of aanleiding.
- Gebouwd: WordPress-site in Elementor. Hoofdpagina die de diensten uitlegt en
  naar contact leidt, inhoud op basis van zoekwoordenonderzoek naar airco laten
  plaatsen, WooCommerce-productpagina's per airco en een contactpagina.
  Opgeleverd en gefactureerd in oktober 2025.
- Resultaat: de site levert aanvragen op. SEO-check van 4 november 2026:
  Google Maps-posities 2 tot 4 in Weesp. Er is geen nulmeting en er zijn geen
  aanvraagcijfers; noem geen percentages of aantallen aanvragen.
- Lopend: uitbreiding met warmtepompen (offerte getekend 16 november 2026).
- Noem het projectbedrag niet op de site.

## Homepage en menu (besluit Joris, 18 november 2026)

De homepage is vervangen door een kortere opzet voor de installateur-avatar.
Opbouw en vaste regels staan in `AGENTS.md` (secties Homepage en Menu). De
vier projectrijen koos Joris zelf: Haveka Installatie, Mike's Pianoshow,
Supper omzetdashboard en Gratis planten. Joris bevestigde dat "AI-workshops
voor gemeente Leiden en gemeente Haarlem" bij de klantnamen mag staan.

## Dienstpagina website laten maken of vernieuwen (4 december 2026)

`/website-vernieuwen/` is de dienstpagina waar Google-bedrijfsprofielposts
naartoe linken: website laten maken of vernieuwen voor zzp'ers en kleine
bedrijven (1–5 pagina's) in Amsterdam, Haarlem, Hoofddorp, Heemstede en
Beverwijk. De pagina is indexeerbaar en staat in de sitemap.

Interne links: op de homepage in de dienstenblokken websites en onderhoud,
als compacte link onder Meer werk, en in het blogartikel over een WordPress-
website verbeteren of opnieuw laten maken. Bewust niet in het hoofdmenu.

Prijzen op de pagina zijn de algemene vanafprijzen van de site: website
vanaf €750, complete site vanaf €1.400, maatwerk vanaf €2.000, excl. btw.
In de paginatekst geen extra huisadres of telefoon als oproep tot actie;
contact loopt via het formulier en mail. Het standaardhoofdmenu, de
telefoonlink in de header en de sitebrede footer blijven staan.

