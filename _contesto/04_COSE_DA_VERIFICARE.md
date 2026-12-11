// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### <<<<<<<<<<<<<<<<<<<<<<<<<<<< COSE DA VERIFICARE >>>>>>>>>>>>>>>>>>>>>>>>>>>>
- Se aggiorno la pagina mentre c'è una sincro in corso e riprovo mi appare questo messaggio: `Another thumbnail regeneration is already running.`
Potremmo pensare ad un modo per resettarlo?
- il `lock` viene salvato in `var/cache/thumbnail_regeneration`

- Potremmo evitare che si possa chiudere la pagina, mi pare che ci sia qualcosa che mostra un avviso in JS
- devo capire i vari step mostrati durante la rigenerazione