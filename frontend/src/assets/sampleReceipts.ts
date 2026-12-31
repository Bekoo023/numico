// Fictional shops and amounts, shared by the receipt scene and the example list on the homepage.
export type SampleReceipt = { shop: string; place: string; date: string; vatRate: 9 | 21; items: [string, number][] };

export const sampleReceipts: SampleReceipt[] = [
  { shop: "STUDIO PAPIER", place: "Utrecht", date: "12-11-2026", vatRate: 21, items: [["Notitieboek A5", 1295], ["Fineliner 4x", 980], ["Printpapier", 2620]] },
  { shop: "CAFÉ DE HOEK", place: "Rotterdam", date: "03-11-2026", vatRate: 9, items: [["2 Koffie", 720], ["Appeltaart", 465]] },
  { shop: "BOUWMARKT NOORD", place: "Groningen", date: "28-10-2026", vatRate: 21, items: [["Schroeven 200x", 849], ["Muurverf wit", 3295], ["Kwast", 599], ["Afplaktape", 425]] },
  { shop: "TAXI CENTRAAL", place: "Den Haag", date: "19-11-2026", vatRate: 9, items: [["Rit 14,2 km", 3480]] },
  { shop: "DRUKKERIJ BLOK", place: "Zwolle", date: "07-10-2026", vatRate: 21, items: [["Visitekaartjes", 4950], ["Flyers 250x", 6275]] },
  { shop: "TANKSTATION OOST", place: "Apeldoorn", date: "22-11-2026", vatRate: 21, items: [["Euro 95 38,4 L", 7219], ["Ruitenvloeistof", 595]] },
  { shop: "LUNCHROOM PLUK", place: "Haarlem", date: "14-10-2026", vatRate: 9, items: [["Lunch 2 pers.", 2850], ["Verse jus", 890], ["Soep", 750]] },
  { shop: "KABELHUIS", place: "Eindhoven", date: "30-10-2026", vatRate: 21, items: [["USB-C kabel", 1499], ["Laptopstandaard", 3995]] },
  { shop: "BOEKHANDEL LINDE", place: "Leiden", date: "05-11-2026", vatRate: 9, items: [["Vakboek", 4250]] },
  { shop: "PARKEREN ZUID", place: "Amsterdam", date: "17-11-2026", vatRate: 21, items: [["3 u 20 min", 1870]] },
  { shop: "FOTO VAN DAM", place: "Breda", date: "11-10-2026", vatRate: 21, items: [["Geheugenkaart", 3450], ["Statiefplaat", 1825], ["Lensdoek", 575]] },
  { shop: "GROENE BALIE", place: "Nijmegen", date: "25-11-2026", vatRate: 21, items: [["Kantoorplant", 2495], ["Pot 21 cm", 1250]] },
];

export const totalOf = (receipt: SampleReceipt) => receipt.items.reduce((sum, [, cents]) => sum + cents, 0);
export const vatOf = (receipt: SampleReceipt) => Math.round(totalOf(receipt) * receipt.vatRate / (100 + receipt.vatRate));
export const amount = (cents: number) => (cents / 100).toLocaleString("nl-NL", { minimumFractionDigits: 2, maximumFractionDigits: 2 });
