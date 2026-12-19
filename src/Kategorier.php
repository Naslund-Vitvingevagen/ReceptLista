<?php
// src/Kategorier.php
//
// Kategorisering av inköpslistans ingredienser (t.ex. Mejeri, Bröd, Kött)
// så att listan sorteras i butiksordning – som en vanlig butiksrunda.
//
// SÅ HÄR LÄGGER DU TILL EN EGEN KATEGORI (eller ändrar ordningen):
//   1. Lägg till kategorins namn i listan ORDNING nedan. Ordningen i listan
//      ÄR sorteringsordningen i inköpslistan (första kategorin visas överst).
//   2. Lägg till nyckelord för kategorin i NYCKELORD nedan, så att
//      ingredienser känns igen automatiskt (t.ex. 'grädde' -> Mejeri).
//      Nyckelorden matchas som delsträngar, och DET LÄNGSTA nyckelordet
//      vinner (så 'tomatpuré' slår 'tomat').
//   3. AI:n (Mistral) får automatiskt den uppdaterade listan i sin
//      instruktion – inget mer behöver ändras.
//
// Kategorin sparas i kolumnen `kategori` i tabellen shopping_list.
// Ingredienser som inte matchar något nyckelord hamnar i "Övrigt".

namespace App;

class Kategorier
{
    // Alla kategorier i BUTIKORDNING – denna ordning styr sorteringen.
    // Lägg till fler kategorier här (och nyckelord i NYCKELORD nedan).
    public const ORDNING = [
        'Frukt & grönt',
        'Bröd',
        'Mejeri',
        'Kött & chark',
        'Fisk & skaldjur',
        'Frysvaror',
        'Skafferi',
        'Kryddor',
        'Drycker',
        'Övrigt',
    ];

    // Nyckelord per kategori. Matchning: ingrediensnamnet (gemener) innehåller
    // nyckelordet som delsträng. Längsta träffande nyckelord vinner, så
    // specifika ord slår allmänna ('tomatpuré' slår 'tomat', 'mjölk' slår 'mjöl').
    // Utöka listan fritt – det är den som avgör var okända ingredienser hamnar.
    private const NYCKELORD = [
        'Frukt & grönt' => [
            'lök', 'vitlök', 'rödlök', 'gul lök', 'purjolök', 'gräslök',
            'potatis', 'morot', 'tomat', 'gurka', 'paprika', 'sallad', 'isberg',
            'spenat', 'broccoli', 'blomkål', 'brysselkål', 'grönkål', 'vitkål',
            'svamp', 'champinjon', 'kantarell', 'selleri', 'palsternacka',
            'rotfrukt', 'rödbeta', 'ärtor', 'sockerärtor',
            'avokado', 'citron', 'lime', 'apelsin', 'äpple', 'banan', 'päron',
            'ananas', 'mango', 'vindruvor', 'jordgubbar', 'hallon', 'blåbär',
            'basilika', 'persilja', 'koriander', 'dill', 'mynta', 'ruccola',
            'ingefära', 'färsk chili', 'grönsak', 'frukt', 'salladslök',
        ],
        'Bröd' => [
            'bröd', 'limpa', 'fralla', 'bulle', 'baguette', 'ciabatta',
            'tortilla', 'pitabröd', 'pita', 'wrap', 'knäckebröd', 'knäcke',
            'skorpa', 'ströbröd', 'panko', 'surdegsbröd', 'hamburgerbröd',
            'korvbröd', 'tekaka', 'rågsikt', 'fullkornsbröd',
        ],
        'Mejeri' => [
            'mjölk', 'grädde', 'ost', 'smör', 'margarin', 'yoghurt', 'yoggi',
            'fil', 'kefir', 'kvarg', 'kesella', 'keso', 'gräddfil', 'fraiche',
            'créme', 'creme', 'mozzarella', 'parmesan', 'feta', 'cheddar',
            'halloumi', 'ägg', 'äggula', 'proteinpulver',
        ],
        'Kött & chark' => [
            'kött', 'kyckling', 'fläsk', 'nöt', 'färs', 'filé', 'bacon',
            'skinka', 'korv', 'köttbullar', 'hamburgare', 'kotlett', 'revben',
            'entrecote', 'ryggbiff', 'fläskfilé', 'kassler', 'salami',
            'pepparoni', 'prosciutto', 'lever', 'njure', 'quorn', 'tofu',
            'sojafärs', 'vegofärs', 'ankbröst', 'lamm',
        ],
        'Fisk & skaldjur' => [
            'fisk', 'lax', 'torsk', 'sej', 'kolja', 'röding', 'öring',
            'räkor', 'kräftor', 'krabba', 'krabb', 'musslor', 'bläckfisk',
            'tonfisk', 'sill', 'strömming', 'ansjovis', 'rökt lax',
        ],
        'Frysvaror' => [
            'fryst', 'frysta', 'frys', 'glass', 'sorbet', 'frysta bär',
            'wokmix', 'frysmix', 'färdigpizzor', 'pommes',
        ],
        'Skafferi' => [
            'pasta', 'spagetti', 'makaroner', 'rigatoni', 'penne', 'fusilli',
            'tagliatelle', 'lasagne', 'ravioli', 'tortellini', 'gnocchi',
            'nudlar', 'ris', 'risotto', 'couscous', 'quinoa', 'bulgur',
            'mjöl', 'vetemjöl', 'rågmjöl', 'socker', 'florsocker', 'farinsocker',
            'olja', 'olivolja', 'rapsolja', 'vinäger', 'balsamico', 'soja',
            'teriyakisås', 'sås', 'ketchup', 'senap', 'majonnäs', 'aioli',
            'tomatpuré', 'passata', 'krossade tomater', 'konserver', 'burk',
            'burkar', 'buljong', 'fond', 'honung', 'sylt', 'marmelad',
            'flingor', 'musli', 'gryn', 'havregryn', 'linser', 'bönor',
            'kikärtor', 'kidneybönor', 'svarta bönor', 'majs', 'ananasringar',
            'kokosmjölk', 'kokos', 'jordnötter', 'cashewnötter', 'mandlar',
            'valnötter', 'solrosfrön', 'pumpakärnor', 'russin', 'dadlar',
            'bakpulver', 'vaniljsocker', 'kakao', 'choklad', 'strössel',
            'fisksås', 'ostronsås', 'sriracha', 'tabasco', 'worcestersås',
            'rispapper', 'glasnudlar', 'sesamolja', 'tahini', 'miso',
        ],
        'Kryddor' => [
            'krydda', 'tacokrydda', 'chiliflakes', 'chili', 'paprikapulver',
            'spiskummin', 'kanel', 'kardemumma', 'curry', 'oregano', 'timjan',
            'rosmarin', 'salvia', 'dragon', 'muskot', 'nejlika', 'saffran',
            'gurkmeja', 'ingefärspulver', 'vitlökspulver', 'lökpulver',
            'salt', 'flingsalt', 'peppar', 'svartpeppar', 'vitpeppar',
            'cayennepeppar', 'paprikakrydda', 'grillkrydda', 'allkrydda',
            'örtkrydda', 'italiensk krydda', 'fem peppar', 'sesamfrön',
        ],
        'Drycker' => [
            'vodka', 'vin', 'rödvin', 'vitvin', 'matlagningsvin', 'sprit',
            'likör', 'cider', 'läsk', 'juice', 'saft', 'kaffe', 'espresso',
            'tonic', 'sodavatten', 'mineralvatten', 'vatten', 'kombucha',
            'energidryck', 'smoothie',
        ],
    ];

    /**
     * Normaliserar en kategori som AI:n föreslagit: matchar mot ORDNING
     * (skiftlägesokänsligt) och returnerar det kanoniska namnet.
     * Returnerar null om kategorin inte finns i listan – då får
     * nyckelordsmappningen bestämma i stället.
     */
    public static function normalisera(?string $kategori): ?string
    {
        if ($kategori === null || trim($kategori) === '') {
            return null;
        }
        $sokt = mb_strtolower(trim($kategori));
        foreach (self::ORDNING as $k) {
            if (mb_strtolower($k) === $sokt) {
                return $k;
            }
        }
        return null;
    }

    /**
     * Slår upp kategori via nyckelord. Längsta träffande nyckelord vinner
     * (så 'tomatpuré' slår 'tomat' och 'mjölk' slår 'mjöl').
     * Returnerar null om inget nyckelord matchar.
     */
    public static function franNyckelord(string $ingrediens): ?string
    {
        $namn = mb_strtolower($ingrediens);
        $basta = null;
        $bastaLangd = 0;
        foreach (self::NYCKELORD as $kategori => $ord) {
            foreach ($ord as $nyckelord) {
                $langd = mb_strlen($nyckelord);
                if ($langd > $bastaLangd && str_contains($namn, $nyckelord)) {
                    $basta = $kategori;
                    $bastaLangd = $langd;
                }
            }
        }
        return $basta;
    }

    /**
     * Bestämmer kategorin för en ingrediens: AI:ns kategori om den är giltig,
     * annars nyckelordsmappningen, annars "Övrigt".
     */
    public static function kategoriFor(string $ingrediens, ?string $aiKategori = null): string
    {
        return self::normalisera($aiKategori)
            ?? self::franNyckelord($ingrediens)
            ?? 'Övrigt';
    }

    /**
     * Sorteringsindex för en kategori (0 = högst upp). Okända kategorier
     * hamnar sist. Används vid sortering av inköpslistan.
     */
    public static function sorteringsIndex(string $kategori): int
    {
        $index = array_search($kategori, self::ORDNING, true);
        return $index === false ? count(self::ORDNING) : $index;
    }
}
