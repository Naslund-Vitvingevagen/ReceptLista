# Feature: Lagg till uppgift

## Avsikt
Anvandaren ska kunna lagga till en ny uppgift i listan via formularet
pa startsidan.

## Begransningar
- All databaskommunikation gar via App\Db::query() - aldrig ra SQL.
- Inget extra JS-ramverk - ren fetch + DOM.
- Titel far inte vara tom.

## Acceptanskriterier
- POST /api/tasks.php med giltig titel svarar 201 och uppgiften syns
  i listan efter reload.
- POST med tom titel svarar 422 utan att skriva till databasen.
- Ett SQL-injektionsforsok i title-faltet skadar inte databasen
  (se tests/DbTest.php).
