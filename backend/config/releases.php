<?php

// Improvements the owner gets a mail about once they are live (owner:releases), oldest first.
// Add an entry with a new id to every release that users or the owner notice; never reuse or change an id.
return [
    '2026-12-eigenaar-mails' => [
        'title' => 'Numico houdt je op de hoogte',
        'items' => [
            'Elke maandagochtend krijg je een weekbericht met cijfers en advies.',
            'Je krijgt direct een mail als er iets kapot is, als veel bonnen niet te lezen zijn of als je OpenAI-tegoed op is.',
            'Na elke verbetering krijg je een mail zoals deze.',
        ],
    ],
    '2026-12-goedkeuren-in-een-klik' => [
        'title' => 'Goedkeuren in één klik',
        'items' => [
            'Ondernemers keuren alle bonnen zonder bijzonderheden in één keer goed.',
            'Duidelijke bankbetalingen worden in dezelfde klik gekoppeld.',
            'Numico vraagt zelf of een leverancier voortaan altijd dezelfde categorie krijgt.',
        ],
    ],
    '2026-12-weekmail-ondernemers' => [
        'title' => 'Weekmail voor ondernemers',
        'items' => [
            'Ondernemers krijgen op vrijdagochtend een mail met wat er nog openstaat, maar alleen als er iets te doen is.',
            'Daarin staat ook van welke betalingen nog een bon mist.',
            'Op de pagina Bank geven ze aan dat een betaling geen bon nodig heeft, zoals huur of belasting.',
        ],
    ],
    '2026-12-kwartaalpakket' => [
        'title' => 'Kwartaalpakket voor de boekhouder',
        'items' => [
            'Ondernemers downloaden per kwartaal één bestand met alle bonnen, een overzicht van de btw en een lijst van betalingen zonder bon.',
            'Ze zien vooraf wat er voor dat kwartaal nog mist.',
            'Kort na het einde van een kwartaal krijgen ze een mail dat het pakket klaarstaat.',
        ],
    ],
    '2026-12-welkomstscherm' => [
        'title' => 'Welkomstscherm voor nieuwe gebruikers',
        'items' => [
            'Nieuwe gebruikers zien op het overzicht stap voor stap hoe ze beginnen, tot alles is ingesteld.',
            'In je weekbericht staat nu hoeveel accounts elke stap hebben gehaald. Zo zie je waar mensen vastlopen.',
        ],
    ],
    '2026-12-privacyverklaring' => [
        'title' => 'Privacyverklaring op de website',
        'items' => [
            'Op mynumico.com/privacy staat wat Numico bewaart, waarom, waar en hoelang.',
            'Nieuwe gebruikers zien de link voordat ze hun account aanmaken.',
        ],
    ],
    '2026-12-privacy-verbeterd' => [
        'title' => 'Gegevens beter gewist en minder naar de AI',
        'items' => [
            'Verwijdert iemand een account terwijl de opslag hapert, dan blijft Numico proberen de bonbestanden te wissen. Lukt dat na een uur nog niet, dan krijg je een mail.',
            'De assistent stuurt alleen nog mee wat voor de vraag nodig is.',
            'De privacyverklaring vertelt precies hoelang back-ups blijven staan.',
        ],
    ],
    '2026-12-minder-gegevens' => [
        'title' => 'Minder vragen bij registreren en een duidelijkere privacyverklaring',
        'items' => [
            'Numico vraagt niet meer naar leeftijd, aanhef en aantal werknemers. Die gegevens werden nergens voor gebruikt.',
            'De assistent zoekt alleen nog op internet bij belastingvragen.',
            'Komt een verwijderd account terug doordat er een back-up is teruggezet, dan kan het met één opdracht opnieuw worden gewist.',
            'De privacyverklaring is aangevuld na de AVG-controle.',
        ],
    ],
    '2026-12-backups-7-dagen' => [
        'title' => 'Back-ups blijven 7 dagen bewaard',
        'items' => [
            'De dagelijkse back-up van de database blijft 7 dagen staan in plaats van 1. Een fout die je pas later ontdekt, is zo vaker te herstellen.',
            'De privacyverklaring is daarop aangepast.',
        ],
    ],
    '2026-12-bonnen-backup' => [
        'title' => 'Elke nacht een back-up van de originele bonnen',
        'items' => [
            'Numico bewaart van elke originele bon een kopie in een tweede afgesloten opslag in de EU.',
            'Mislukt de back-up of verdwijnt er een bestand, dan krijg je een mail. Verdwenen bestanden zijn terug te zetten.',
            'Verwijdert iemand een account, dan verdwijnt ook de kopie.',
        ],
    ],
    '2026-12-nieuwe-stijl' => [
        'title' => 'Numico heeft een nieuwe stijl',
        'items' => [
            'De homepage laat met bewegende bonnetjes zien hoe Numico werkt: een foto maken, nakijken en klaar.',
            'Het dashboard is lichter en rustiger. Je bedrijfsnaam staat niet meer in het menu en Mijn account staat linksonder.',
            'Ondernemers zien hun cijfers, laatste bonnen en uitgaven per categorie meteen op het overzicht.',
        ],
    ],
    '2026-12-vragen-en-klein-menu' => [
        'title' => 'Eén vraag tegelijk en een kleiner menu',
        'items' => [
            'Op het overzicht stelt Numico één vraag tegelijk: klopt deze bon, hoort hij bij deze betaling, heb je hier een bon van? Een verkeerde klik op een bon is meteen terug te draaien.',
            'Het menu heeft nog twee onderdelen: Overzicht en Bonnen. Bank staat bij Bonnen en Regels staat bij Mijn account.',
            'De assistent is voorlopig uit het menu en van de website gehaald. De pagina zelf bestaat nog.',
        ],
    ],
    '2027-01-openbare-paginas' => [
        'title' => 'Numico in zoekmachines',
        'items' => [
            'Zoekmachines kunnen de vier openbare pagina’s direct lezen. De sitemap verwijst alleen naar die pagina’s.',
        ],
    ],
    '2027-01-deelvoorbeeld' => [
        'title' => 'Meer openbare pagina’s en een deelvoorbeeld',
        'items' => [
            'De homepage en de pagina Mogelijkheden noemen nu bonnetjes scannen en de zzp-boekhouding.',
            'Er zijn drie pagina’s bij: bonnetjes scannen als zzp’er, bonnen digitaal bewaren en bonnen aanleveren bij je boekhouder.',
            'Zolang aanmelden dicht is, kunnen bezoekers je mailen om bericht te krijgen als het weer kan.',
            'Wie een link naar Numico deelt, ziet een afbeelding met titel en uitleg.',
        ],
    ],
];
