# Piano di implementazione

## Consegna corrente: reset del progresso e avviso di abbandono

Modificati soltanto `js/pages/image-settings/index.ts`, `thumbnail-regenerator.ts`, il test frontend esistente e la documentazione di contesto. Reset prima dell'apertura tramite `showPhase()` per entrambe le etichette, pulizia completa di barra/contatori/ARIA/messaggi/pulsanti; handler locale `beforeunload` da `started` a `settled`, compreso cancel precedente senza popup di progresso. `started` di start spostato nel `try` per il ripristino garantito dopo errori iniziali. Backend, protocollo e lock invariati.

**Test aggiornato e revisionato staticamente, non eseguito:** aggiunto un caso a `thumbnail-regenerator.spec.js` che solleva un'eccezione nel listener `started` di start e verifica errore, nessuna richiesta, `settled` e `running=false`. Gli altri casi di arresto ordinario e cancel precedente restano invariati. Nessun nuovo test DOM o framework; controllo visuale e browser affidato alla prova BO.

Da `D:/cms/Prestashop/_Github/PrestaShop-dev/admin-dev/themes/new-theme`, con dipendenze disponibili, comandi riservati all'utente:

```powershell
$env:NODE_ENV = 'test'
$env:TS_NODE_FILES = 'true'
node node_modules/mocha/bin/mocha.js --require ts-node/register --require tsconfig-paths/register --reporter spec tests/pages/image-settings/thumbnail-regenerator.spec.js
npm run build
```

**Verifiche manuali pendenti**, dopo ricarica degli asset senza cache:

1. Terminare una rigenerazione, poi avviarne un'altra: prima dell'apertura entrambe le etichette mostrano `Preparing images...`, senza dominio/separatore residuo, contatore precedente, messaggio o valore ARIA ereditato. Ripetere dopo Stop ed errore; pulsanti e animazione iniziali corretti.
2. Durante start/batch e attesa dopo Stop tentare refresh, chiusura o navigazione: avviso nativo dove supportato. Scegliere di restare: nessun cancel o interruzione automatica, elaborazione ancora regolare. Dopo successo, annullamento, errore o conflitto concluso non deve restare il nostro avviso.
3. Cancel del run precedente: conferma chiusa, form disabilitato durante la richiesta e avviso di abbandono attivo; nessuna apertura/aggiornamento del progresso. Successo/errore tramite notifiche native, form ripristinato, listener rimosso e nessun riavvio automatico.
4. Verificare che un altro listener `beforeunload` già registrato continui a ricevere l'evento dopo la rimozione del nostro; un eventuale avviso di altri componenti resta legittimo. Testo/lingua del dialogo dipendono dal browser; su mobile alcune uscite non emettono l'evento.

Nessun test, build, lint o verifica funzionale eseguiti da Codex; sola revisione statica e controllo del formato/diff. Modifiche nel working tree senza staging o commit. Titolo suggerito: `Ripristino della modale e avviso di abbandono durante la rigenerazione delle miniature`. Fermarsi per revisione dell'utente senza avviare altre attività della roadmap.

## Modalità operativa permanente e consegna della correzione UI

**Regola prevalente:** staging e commit sono effettuati esclusivamente dall'utente. Codex lascia le modifiche nel working tree senza staging, non crea commit e non effettua push, squash, rebase o amend. Suggerisce un titolo in italiano e si ferma per revisione/verifiche dell'utente. Test, build e controlli funzionali solo su esplicita autorizzazione. Le precedenti istruzioni di commit automatici sono sostituite da questa regola; i riferimenti alle vecchie consegne restano storici.

Problema BO successivo a `a8325c2cc108`: dopo conferma di Stop del run precedente si riapre il progresso. Correzione approvata implementata in `js/pages/image-settings/index.ts` e `thumbnail-regenerator.ts`: riuso di `cancelling`, controlli del form disabilitati durante cancel, nessuna apertura/aggiornamento del progresso, notifiche native traducibili e ripristino dopo successo/errore; eventi iniziali dentro il `try`. Nessun backend o template modificato, nessun riavvio automatico; arresto durante rigenerazione invariato.

`thumbnail-regenerator.spec.js` aggiornato e revisionato staticamente, **non eseguito**: verifica degli eventi con `cancelling=true`, ripristino dello stato dopo eccezione iniziale, nessun successo se la risposta non conferma lo stesso run annullato. Restano i casi esistenti di sequenzialità, arresto dopo batch corrente, doppio invio, errori HTTP/rete senza retry. Nessuna nuova infrastruttura di test; verifica del rendering affidata alla prova BO.

Da `D:/cms/Prestashop/_Github/PrestaShop-dev/admin-dev/themes/new-theme`, con dipendenze disponibili, comandi riservati all'utente:

```powershell
$env:NODE_ENV = 'test'
$env:TS_NODE_FILES = 'true'
node node_modules/mocha/bin/mocha.js --require ts-node/register --require tsconfig-paths/register --reporter spec tests/pages/image-settings/thumbnail-regenerator.spec.js
npm run build
```

Per la successiva prova BO ricaricare gli asset senza cache. Verifiche manuali mirate:

1. Ripetere avvio/refresh/nuovo tentativo/conferma Stop: la conferma si chiude; nessuna riapertura o aggiornamento del progresso, form disabilitato fino al termine, un solo POST cancel con run esatto e CSRF. Successo nativo soltanto dopo 200 con `status=cancelled` e stesso run, form riabilitato e nessuna chiamata start/batch automatica. Nuovo avvio solo manuale, senza prenotazione del vecchio run.
2. Lock occupato (409), run sostituito/scaduto (410), proprietario diverso (403), errore di rete: notifica nativa d'errore senza falso successo, retry o popup di progresso; form riabilitato. Rifiuto/chiusura conferma: nessun cancel. Doppi invii non producono richieste aggiuntive.
3. Rigenerazione ordinaria: progresso e indicatori invariati; Stop attende il batch corrente, poi cancel e messaggio nella modale, con Close disponibile al termine. Provare una successiva operazione ordinaria dopo cancel esterno per verificare l'azzeramento della modalità.
4. Lingua BO diversa dall'inglese: messaggio di arresto già tradotto in Twig e messaggi d'errore localizzati nelle notifiche native. Nessun backdrop residuo o blocco dei controlli dopo gli esiti.

Sola revisione statica e controllo del diff/formato: nessun test, lint, build o verifica funzionale eseguiti da Codex. I test PHP del precedente intervento e la riesecuzione pendente del processore conservano lo stato documentato, senza nuove richieste di riesecuzione per questa correzione frontend. Titolo suggerito: `Correzione dell'interfaccia di annullamento della precedente rigenerazione delle miniature`. Fermarsi senza avviare altre attività della roadmap.

## Consegna: annullamento del run precedente dopo refresh — 11 dicembre 2026

Implementazione approvata del problema riscontrato nella prova BO dell'utente: dopo refresh un nuovo avvio incontra la prenotazione precedente e non ne consente l'annullamento. Sei file di produzione modificati: storage, eccezione, controller, client TypeScript, entry della pagina immagini e template del form. Tre test esistenti adeguati. Endpoint, comandi/handler CQRS, processore, servizi, lock e persistenza riutilizzati senza modifiche. Dettagli tecnici nell'analisi; nessun nuovo avvio automatico.

**Preparati e revisionati staticamente, non eseguiti:**

- `ThumbnailRegenerationStorageTest.php`: esclusione del lock senza metadato, run esposto solo al proprietario di un nuovo avvio, guardia sincrona senza metadato, prenotazione invariata dopo conflitto; cancel estraneo rifiutato, cancel ripetuto e continuazione terminale, conferma obsoleta incapace di annullare il run sostitutivo.
- `ImageSettingsControllerTest.php`: risposta 409 con campo opzionale solo per start e codice appropriato, conflitto senza metadato e altro errore; nessuna esposizione su cancel; comando cancel con run richiesto e impiegato derivato dal contesto server, ignorando il valore inviato dal browser.
- `thumbnail-regenerator.spec.js`: riconoscimento del solo conflitto valido, assenza di richieste automatiche dopo il conflitto, cancel esplicito con run esatto e CSRF, blocco di doppi cancel/start durante la richiesta, errori 403/409/410/rete senza retry o falso annullamento.

**Comandi ancora da eseguire dall'utente**, dalla root `D:/cms/Prestashop/_Github/PrestaShop-dev`, con PHP e dipendenze coerenti già disponibili. Per integration occorre l'ambiente previsto dal bootstrap integration; il test storage usa cache/lock temporanei e non interroga il database:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsControllerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Image/ThumbnailRegenerationStorageTest.php
```

Da `D:/cms/Prestashop/_Github/PrestaShop-dev/admin-dev/themes/new-theme`, con Node/npm e dipendenze già disponibili:

```powershell
$env:NODE_ENV = 'test'
$env:TS_NODE_FILES = 'true'
node node_modules/mocha/bin/mocha.js --require ts-node/register --require tsconfig-paths/register --reporter spec tests/pages/image-settings/thumbnail-regenerator.spec.js
```

La precedente riesecuzione pendente di `ThumbnailRegenerationProcessorTest.php` resta tale; questa consegna non lo modifica. Nessun risultato precedente viene attribuito ai test ora aggiornati.

**Verifiche BO ancora da effettuare dall'utente**, dopo build standard del tema e cache clear appropriato all'ambiente, secondo la consegna step 6:

1. Su campione di sviluppo avviare un run, aggiornare la pagina e confermare un nuovo avvio: se la prenotazione è leggibile sotto lock, attesi 409 con `cancellableRunId`, chiusura del progresso e una sola conferma; verificare anche con risposta molto rapida. Chiudere/rifiutare: nessun cancel, nessun altro start.
2. Confermare Stop: un solo POST cancel con il run proposto, nessuna riapertura del progresso e notifica nativa di arresto soltanto dopo successo (correzione UI successiva alla consegna iniziale). Immagini già modificate conservate; form riabilitato senza start automatico. Nuovo avvio solo tramite azione manuale. Doppi invii durante entrambe le conferme e durante cancel senza richieste aggiuntive.
3. Due schede dello stesso impiegato: cancel durante batch occupato può restituire 409 senza interromperlo; se cancel riesce fra batch, la vecchia scheda non deve più lavorare sulle immagini. Confermare due volte lo stesso run resta idempotente se il record non cambia.
4. Tenere aperta una conferma per A, annullare A nell'altra scheda e avviare manualmente B; confermare il vecchio cancel: 410, B non annullato. Verificare anche run concluso/scaduto, errore di rete e nessun retry/riavvio o falso successo.
5. Altro impiegato e sincrono/CLI attivo: conflitto senza ID annullabile; cancel diretto di run altrui rifiutato. Token CSRF alterato, profilo senza update e demo continuano a impedire scritture. Cambio shop non impedisce cancel del proprietario.
6. Lingua BO diversa dall'inglese: titolo, spiegazione e pulsanti passano dai cataloghi nativi; nuove stringhe potrebbero richiedere cataloghi aggiornati. Nessuna modale sovrapposta, backdrop residuo o blocco del form dopo chiusura/errore.

Nessun test, build, lint, cache clear o controllo funzionale eseguiti da Codex. Revisione statica, controllo del diff e formato dei file soltanto. Consegna storica nel commit `a8325c2cc108`, `Gestione dell'annullamento di una precedente rigenerazione delle miniature`; da ora staging e commit sono esclusivamente dell'utente. Nessun push, squash, rebase o amend; fermarsi senza avviare ulteriori attività della roadmap.

## Stato operativo corrente

Step 5–6 implementati (`b20ed3556d1`, `db0272126c7`) e rifiniti (`eb7c31cdd69`); revisione globale fino a `27c6a435b2d` positiva. I test automatici mirati precedenti sono stati superati dall'utente, con rotte e servizi verificati. Correzioni successive approvate applicate e revisionate staticamente: test processore/frontend aggiornati da rieseguire. Build, cache clear, prove funzionali/manuali e prestazionali pendenti. Nessuna ulteriore validazione dello step 7 o attività dello step 8 avviata.

Successiva rifinitura dei sei punti approvata e applicata esclusivamente a controller, template del pulsante, test controller e documentazione; dettagli nella sezione seguente. Sequenza degli otto step invariata.

### Correzioni dopo la revisione globale

Revisione del diff completo approvata dall'utente. Modificati solo `js/pages/image-settings/thumbnail-regenerator.ts` e `index.ts` del tema BO, `src/Adapter/Image/ThumbnailRegenerationProcessor.php` e i due test esistenti corrispondenti, oltre ai quattro documenti. Motivi e punti senza intervento nell'analisi tecnica. Regex del rigeneratore, demo sincrono, primitive, budget, CQRS, storage e protocollo invariati.

**Test aggiornati e revisionati staticamente, non eseguiti:** nel caso positivo del processore, due lingue nello stesso batch placeholder ricevono lo stesso oggetto predefinito e il repository lo risolve una sola volta; nel frontend, asserzione finale `finished`, eventi di fase dopo l'avvio delle richieste, cambio dominio e nessuna nuova fase dopo Stop. Riutilizzate suite, mock e file esistenti, nessuna dipendenza o infrastruttura DOM.

Dalla root del repository, con le dipendenze già installate:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/Image/ThumbnailRegenerationProcessorTest.php
```

Da `admin-dev/themes/new-theme`:

```powershell
$env:NODE_ENV = 'test'
$env:TS_NODE_FILES = 'true'
node node_modules/mocha/bin/mocha.js --require ts-node/register --require tsconfig-paths/register --reporter spec tests/pages/image-settings/thumbnail-regenerator.spec.js
```

Nessuna riesecuzione degli altri file richiesta senza nuovi rischi. Build standard `npm run build` del tema e cache clear restano dell'utente, secondo i comandi già presenti nella consegna step 6. Successiva prova BO: al primo batch di ogni nuova fase/dominio, etichetta corretta e barra indeterminata senza contatori precedenti; al risultato, contatori confermati; Stop e terminali invariati. Costi di regex, liste, preparazione e singolo resize/hook restano da misurare. Nessun test, build o controllo funzionale eseguito da Codex; fermarsi per revisione, senza ulteriori attività degli step 7–8.

### Esiti delle verifiche dopo `eb7c31cdd69`

**Storico prima delle correzioni della revisione globale:** gli esiti sotto restano validi per le versioni allora eseguite. Non attribuirli alle successive modifiche del processore/client e dei relativi test.

Fonte: risultati comunicati dall'utente, che ha eseguito le verifiche; Codex non ha rieseguito test, build o verifiche funzionali. Revisione statica degli step 5–6, inclusa la rifinitura, completata con esito positivo.

**PHP:** Windows, PHP 8.5.10, PHPUnit 10.5.63. `ImageSettingsControllerTest.php`: 15 test superati, 57 asserzioni, nessun errore o fallimento; una deprecazione PHPUnit di origine non ancora accertata. Gli altri cinque file PHP già validati e non modificati non sono stati rieseguiti. Considerando l'ultima esecuzione di ciascuno dei sei file: **37 test PHP superati e 164 asserzioni**. È un riepilogo delle ultime esecuzioni per file, non una nuova esecuzione cumulativa o dell'intera suite.

**Rotte:** registrazione positiva per `admin_image_settings_thumbnail_regeneration_start`, `admin_image_settings_thumbnail_regeneration_batch`, `admin_image_settings_thumbnail_regeneration_cancel` e `admin_image_settings_regenerate_thumbnails`. Tutte POST; le tre nuove AJAX con formato JSON e associate ad `AdminImages`.

**Servizi:** registrazione positiva di `StartThumbnailRegenerationHandler`, `RegenerateThumbnailsBatchHandler`, `CancelThumbnailRegenerationHandler` e `ThumbnailRegenerationProcessor`. I tre handler hanno il tag `messenger.message_handler`, sono associati ai rispettivi comandi e ricevono il processore come dipendenza. Le segnalazioni di inlining dei servizi privati nel container Symfony non sono errori. Questa verifica non equivale alla prova funzionale di una richiesta BO.

**Frontend:** `admin-dev/themes/new-theme/tests/pages/image-settings/thumbnail-regenerator.spec.js`, eseguito con Mocha: **4 test superati in 45 ms**. Verificati doppio avvio/arresto dopo il batch corrente; stato `failed` anche con codice zero; adattamento sulle unità effettive e reset al cambio fase; rete senza retry. Warning Node.js non bloccante `MODULE_TYPELESS_PACKAGE_JSON`: nessuna modifica a `package.json` richiesta per questa attività.

**Totale mirato step 2–6:** 37 test PHP + 4 frontend = **41 test superati**, 164 asserzioni PHP, nessun errore o fallimento. Non è completata la validazione funzionale dell'implementazione.

**Ancora da effettuare dall'utente:** compilazione asset frontend, pulizia cache, verifiche funzionali BO, verifiche manuali dei percorsi sincrono e CLI, verifiche prestazionali. Validazione finale riservata allo step 7, non avviato. Comandi e procedura manuale sono conservati nelle sezioni delle consegne sotto; non serve rieseguire automaticamente quanto già verificato senza nuove modifiche o rischi concreti.

### Rifinitura circoscritta degli step 5–6

- `ImageSettingsController.php`: fallback traducibile degli errori secondo la fase già restituita, con codici esistenti prioritari e log invariati; nessuna modifica al percorso sincrono.
- `form-regenerate-thumbnails.html.twig`: rimossa solo `btn-confirm-form` dal pulsante. Nessuna modifica TypeScript o agli asset compilati.
- `ImageSettingsControllerTest.php`: azione batch nel test CSRF (403 e nessun dispatch); parametrizzato il test degli stati falliti con nove casi, riutilizzando i mock esistenti. Copre le sei fasi, fallback assente/sconosciuto e priorità del codice, mantenendo il controllo sui dettagli sensibili.
- Revisione statica completata; test aggiornati successivamente **superati dall'utente**, come registrato sopra. Validazione funzionale ancora pendente. Gli altri tre punti della revisione non richiedono modifiche. Step 7 non avviato.

Verifica mirata dalla root del repository:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsControllerTest.php
php bin/console cache:clear --env=dev
# In alternativa al cache clear dev, se il BO usa prod:
php bin/console cache:clear --env=prod --no-debug
```

Il test completo comprende anche il percorso sincrono del controller. Nessun test frontend o rebuild aggiuntivo necessario per questa rifinitura: JavaScript invariato e classe residua priva di listener core. Test frontend successivamente superati; restano pendenti la build iniziale degli step 5–6 e le verifiche BO già documentate più avanti. Controllo manuale pertinente: conferma/avvio invariati; su errore noto il messaggio indica la fase senza percorsi, mentre i codici di contesto/stato conservano il messaggio prioritario. Nuove stringhe estraibili dal sistema nativo; cataloghi aggiornati necessari per la localizzazione effettiva.

Step 2–4 implementati e consolidati (`3bf89c19efd`). L'11 dicembre 2026 l'utente ha eseguito tutti i sei file di test mirati degli step 2–4 sul codice consolidato (`3bf89c19efd`): 23 test, 109 asserzioni, nessun errore o fallimento. Registrazione del processore nel container Symfony confermata. Deprecazioni presenti, origine non ancora accertata. Esiti e comandi in `03_IMPLEMENTATION_PLAN.md`, sezione «Validazione automatica degli step 2–4». Verifiche manuali e prestazionali ancora pendenti. Stato storico precedente agli step 5–6, ora implementati e verificati nei limiti indicati sopra. Sequenza degli otto step invariata.

## Stato e riferimenti

Piano per `develop`, basato sul commit sorgente `61a8cbef88aaecd49b7317a0add100785577ebf5`. Branch corrente `improvement/batch-thumbnail-regeneration`; HEAD iniziale dello step 4 `4a979b9baed`, working tree pulito l'11 dicembre 2026. **Step 2–4 implementati e revisionati staticamente.** Tutte le proposte progettuali residue approvate dall'utente il 10 dicembre 2026; approfondimento completato. Dipendenze allineate; test automatici mirati eseguiti con esito positivo; verifiche manuali pendenti. Commit separati autorizzati per step; nessun push.

Leggere [00_ROADMAP.md](00_ROADMAP.md), [01_CONTEXT.md](01_CONTEXT.md) e [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md) prima di applicare il piano. I nomi delle nuove classi sono proposti; adattarli alle convenzioni locali senza ampliare lo scope.

Il piano è modificabile: applicare KISS, DRY, YAGNI e gli altri principi di `01_CONTEXT.md`. Ogni nuova classe, servizio, metodo o dipendenza richiede una giustificazione concreta. Segnalare e valutare semplificazioni prima di procedere; nessun refactoring accessorio, astrazione preventiva o estensione dello scope senza approvazione.

**Test minimi per step:** ogni step implementativo (2–6) comprende creazione o aggiornamento dei soli test realmente necessari a funzionalità introdotte e rischi concreti di regressione, preferendo i test esistenti. Codex revisiona staticamente codice e test, senza eseguire autonomamente test o verifiche funzionali. Fornisce all'utente comandi esatti, directory di lavoro, prerequisiti e indicazioni manuali con risultati attesi. Usare infrastrutture PrestaShop, test semplici e manutenibili; evitare duplicazioni, mock complessi, astrazioni dedicate superflue e copertura fine a sé stessa. L'utente esegue le verifiche; registrare separatamente preparazione, esecuzione pendente ed esiti verificati. Gli otto step non cambiano e questa regola vale anche allo step 7.

## Strategia

Separare tre responsabilità: primitive di elaborazione condivise, orchestrazione batch, conservazione/protezione dello stato temporaneo. Il percorso sincrono continua a usare i propri metodi completi, delegando alle medesime primitive del batch.

Il BO aggiunge avvio, continuazione e annullamento POST. Non convertire il comando CQRS esistente in un comando parziale e non creare un framework generico di job. **Soluzione approvata:** tre piccoli comandi e relativi handler invocano il processore, con un unico risultato tipizzato condiviso. `.ai/Component/Controller/CONTEXT.md` richiede il bus per le scritture. Le classi aggiuntive rispondono a questa convenzione, non all'introduzione di un aggregato `ImportJob`; eventuali semplificazioni concrete vanno segnalate e valutate prima di procedere.

Per dominio preservare: eliminazione opzionale completa del dominio, generazione, watermark prodotti, placeholder. Aggiungere una preparazione senza effetti sulle immagini per creare le liste del dominio corrente. Una richiesta elabora una fase alla volta, facilitando cursori, contatori e adattamento della dimensione. Il passaggio di fase è registrato lato server, non dedotto dal browser.

## Sequenza delle attività

### 1. Confermare la base e chiudere il progetto minimo

- **Completato staticamente:** branch, commit, pulizia iniziale, confronto con `develop`, call site, servizi, test e istruzioni pertinenti. Sorgenti invariati; solo documentazione nel commit aggiuntivo.
- **Soluzioni approvate:** directory, scadenza logica e cleanup; protocollo di concorrenza/duplicati; unità e budget; controllo della configurazione; integrazione CQRS e compatibilità.
- **Concordato:** singola immagine con tutti i tipi/formati come unità iniziale, singola immagine anche per la filigrana, controlli temporali sincroni invariati e principi guida. Nessuna suddivisione più fine prima di una necessità concreta.
- **Approvazione registrata:** tutte le proposte residue delle sezioni 4, 5 e 8 dell'analisi tecnica, comprese integrazione CQRS, scadenze e guardia BO/CLI. Lo step 1 è completato; restano le verifiche da svolgere negli step implementativi.
- **Rinviato alle verifiche implementative:** compilazione dei container, capienza/tempi degli elenchi, costo singolo resize/hook e permessi web/CLI. È stata verificata la configurazione sorgente dei container, non il loro avvio.
- **Criticità ambientale risolta:** dopo l'aggiornamento dell'utente, le versioni di tutti i 286 pacchetti installati corrispondono al lockfile, senza mancanti o aggiuntivi. Cache v6.4.52 e Lock v6.4.51 allineati; nessuna modifica a dipendenze/lockfile in questa attività. Rimangono future le verifiche runtime/piattaforma.

Gli step 1–4 sono completati a livello implementativo e statico; i test automatici mirati degli step 2–4 sono stati superati dall’utente. Verifiche manuali pendenti. Gli step 5–8 sono futuri, senza anticipazioni in questa consegna.

### 2. Estrarre le primitive e correggere i difetti direttamente coinvolti

- Estrarre dai cicli del rigeneratore le operazioni per sorgente, immagine watermark, placeholder tipo/lingua e file/gruppo di cancellazione.
- Per generazione e filigrana completare tutti i tipi/formati o tutti i moduli dell'immagine prima di avanzare il cursore. Preservare ordine/modalità delle invocazioni e lasciare invariati i controlli temporali del percorso sincrono, compresa la loro collocazione nei cicli esistenti.
- Riutilizzare path factory, `ImageManager::resize()`, formati, fitment e selezione dei file esistenti.
- Mantenere le firme e il percorso effettivo dei metodi pubblici completi; evitare copie dei cicli di resize in un secondo servizio.
- Verificare gli esiti di cancellazione, riutilizzando `ImageNotDeletedException` dove appropriato. Un file già scomparso non deve provocare un errore spurio; un file che rimane non eliminabile deve fermare il processo.
- Gestire nel chiamante il `false` restituito dal metodo di cancellazione esistente.
- Aggiungere `isSubmitted()`/`isValid()` al percorso del form esistente. Preservare scelta iniziale dello switch e semantica dei campi.
- **Test dello step:** aggiornare prioritariamente i test del gestore; aggiungere solo i casi mancanti necessari per preservare generazione/selezione e verificare cancellazione fallita e form invalido. Revisione statica, comandi mirati e istruzioni all'utente; nessuna esecuzione autonoma o duplicazione delle coperture esistenti.

### 3. Implementare stato temporaneo e mutua esclusione

- Pool filesystem in `var/cache/thumbnail_regeneration/state` e lock in `var/cache/thumbnail_regeneration/locks`, namespace indipendente da ambiente/kernel; niente tag di pulizia generale del pool. Nessuna tabella, sessione o servizio concreto dell'importazione.
- Lifetime fisico zero, prenotazione con `lastActivity` e scadenza logica di 15 minuti; stessa finestra approvata per l'ultima risposta terminale. Nessuna durata massima della rigenerazione mentre arrivano batch validi.
- Solo il record corrente e le due liste del dominio corrente. Rimozione liste dopo il dominio/termine; pulizia del pool dedicato prima di un nuovo avvio esplicito, sotto lock e senza prenotazione attiva. Residui possibili fino al prossimo avvio, senza cron/purge dedicato.
- Una sola rigenerazione attiva per installazione; prenotazione tra richieste e lock non bloccante durante l'intera richiesta operativa.
- Validare proprietà dell'esecuzione, contesto, scadenza e progressivo sempre sotto lock.
- Registrare l'inizio del batch prima degli effetti; registrare risultato e cursore prima della risposta HTTP.
- Restituire l'ultima risposta ai duplicati completati, senza rieseguire; rifiutare richieste fuori sequenza o estranee.
- Se il batch precedente resta incerto, interrompere con messaggio esplicito; non ritentare automaticamente filigrane.
- Conservare brevemente la risposta terminale e rilasciare la prenotazione al termine/annullamento; prevedere scadenza per browser scomparso.
- Fare partecipare il gestore sincrono alla stessa protezione, senza alterare la sua natura sincrona. Rilasciare in `finally`.
- Per preservare costruzioni dirette esistenti, proporre l'ultima dipendenza del gestore opzionale con iniezione esplicita da YAML; le istanze manuali senza guardia non sono coordinate. La CLI già cattura l'eccezione e restituisce errore: nessuna modifica prevista alla sua classe.
- Tutti gli accessi allo stato, anche avvio/annullamento, usano il medesimo lock. Non revocare un processo ancora sotto lock perché ha superato la scadenza logica; aggiornare l'attività a fine batch riuscito.
- Cache mancante/illeggibile o lista persa: rifiuto della continuazione, mai ricostruzione dopo effetti distruttivi. Salvataggio pre-batch fallito: zero effetti; salvataggio finale fallito: errore e batch incerto, senza successo o replay.
- La deduplicazione riguarda solo il run corrente: nessuno storico illimitato. Un vecchio run sostituito/scaduto non riparte tramite continuazione; nuovi avvii solo espliciti, senza retry automatici del client.
- **Test dello step:** creare/aggiornare pochi casi mirati che dimostrino esclusione concorrente e assenza di replay distruttivo dopo duplicati o stato incerto. Aggiungere casi di scadenza/persistenza soltanto dove rappresentano rischi distinti non già coperti. Nessuna simulazione articolata: lock reale solo se necessario, con infrastruttura esistente. Revisione statica e comandi per l'utente, senza esecuzione autonoma.

Non dichiarare supporto multi-nodo sulla base del solo `FlockStore`. Per distribuirlo servono stato e lock entrambi condivisi; predisporre soltanto la possibilità di configurarli senza implementare nuova infrastruttura.

### 4. Implementare selezione, cursori e fasi

**Implementato e revisionato staticamente; validazione pendente.** Dettagli della consegna e comandi nella sezione dedicata sotto.

- Prodotti: massimo ID iniziale, conteggio e query limitate per ID crescente; conservare l'iteratore completo esistente per gli altri chiamanti.
- Domini non prodotto: elenco iniziale degli originali nel pool, con `_thumb`, separato dallo stato aggiornato a ogni batch.
- Cancellazione nella directory principale: elenco dei file riconosciuti dalle regole attuali, inclusi quelli senza originale e i placeholder.
- Cancellazione prodotti: batch sulle directory delle immagini censite; nessun cleanup generale degli orfani.
- Generazione: creare solo le destinazioni mancanti; completamento da cursore effettivo, non da `offset + limite`.
- Watermark: fase separata per tutte le immagini previste, stessi moduli e parametri, dopo la generazione.
- Placeholder: suddivisione tipo/lingua, stessi fallback e formati.
- Totali calcolati una volta quando possibile; fase vuota saltata senza loop o divisioni per zero.
- Budget numerico e temporale server; fine del budget come normale risposta parziale. Preservare i limiti del flusso sincrono.
- Verificare il contesto iniziale e le modifiche a impostazioni/tipi rilevanti prima di scrivere. Non simulare uno snapshot che `ImageManager` o i moduli non rispettano.
- Unità concordata per generazione: immagine sorgente con tutti i tipi/formati; cursore limitato all'immagine/nome originale e contatori per immagini. Watermark: immagine con tutti i moduli nell'ordine attuale, preservando eventuali ripetizioni e modalità di invocazione. Placeholder: tipo/lingua; cancellazione: file o directory prodotto. Nessun sottocursore iniziale.
- Budget cooperativo di cinque secondi monotoni e limite server 1–100; almeno una unità se c'è lavoro e non vi sono altri errori, controllo prima delle successive e checkpoint ordinario a budget esaurito. Nessun residuo PHP o margine nel batch; controlli sincroni invariati. Conteggio iniziale non autoritativo se il dataset SQL cambia: completamento dall'esaurimento della selezione, non dal contatore.
- Il budget AJAX approvato è verificato tra immagini: una sola immagine può superarlo. Conservare sorgente/tipo, sorgente/tipo/formato e immagine/modulo come alternative da valutare soltanto in caso di necessità concreta emersa da sviluppo e verifiche, prima di cambiare il piano. Non modificare per questo i controlli temporali sincroni.
- Per la firma core usare le otto chiavi, i tipi e le lingue elencati nell'analisi; confrontare constraint e shop rappresentativo senza applicare filtri shop alle immagini. Configurazioni arbitrarie dei moduli e mutazioni degli originali restano fuori dall'isolamento.
- Non aggiungere chunking delle liste, cursori persistenti di directory o snapshot transazionali SQL senza una necessità dimostrata. La preparazione e la deserializzazione restano costi da verificare.
- **Test dello step:** creare/aggiornare i casi minimi per avanzamento senza salti/ripetizioni e preservazione delle fasi, riutilizzando i casi filesystem dello step 2. Aggiungere solo regressioni concrete per filigrana, placeholder o contesto che le modifiche espongono; non verificare la struttura dei cicli. Revisione statica e comandi per l'utente, senza esecuzione autonoma.

### 5. Esporre il protocollo HTTP

**Implementato e revisionato staticamente; validazione pendente.**

- Aggiungere tre azioni POST sottili: avvio, continuazione batch e annullamento.
- Preservare rotta e comportamento del POST sincrono esistente come percorso disponibile.
- Verificare permessi `AdminImages` e protezione CSRF; all'avvio validare il form, nelle richieste successive token, run e proprietario.
- Non accettare percorsi filesystem arbitrari dal client; ricavare directory e nomi dalle selezioni validate.
- Restituire una forma JSON coerente: run, progressivo, stato, dominio, fase, contatori, unità effettive, cursore/progressione server e messaggi del batch.
- Distinguere conflitto, form invalido, stato scaduto, errore funzionale e risposta tecnica. Fissare i codici HTTP durante l'implementazione.
- Gestire i messaggi destinati al BO tramite il sistema nativo di traduzione, con domini appropriati e stringhe esistenti semanticamente equivalenti ove disponibili. Separare i messaggi funzionali dai dettagli diagnostici interni; non restituire indiscriminatamente messaggi grezzi delle eccezioni. Seguire i pattern del core senza aggiungere dipendenze dal traduttore al processore o allo storage se non necessarie.
- Non ritrasmettere al browser liste complete o oggetti interni; nessuna dipendenza da `crossStepsVars` del CSV.
- Codici approvati come riferimento: 409 conflitto, 410 run perso/scaduto, 422 form invalido, 403 permessi/CSRF, 500 persistenza/errore interno. Verificare che gli attributi di sicurezza non producano redirect HTML nel percorso JSON.
- Mantenere il permesso `update` di `AdminImages` anche per l'eliminazione, come oggi. Valutare `DemoRestricted` coerentemente con le altre azioni mutanti; nessuna migrazione di questo form operativo al sistema delle configurazioni.
- Consentire l'annullamento del proprietario anche dopo cambio di shop/configurazione, perché non produce lavoro sulle immagini. In caso di lock occupato non dichiarare l'annullamento completato.
- **Test dello step:** creare/aggiornare i casi essenziali del contratto degli endpoint e del rifiuto di richieste non valide/non autorizzate, riutilizzando quanto coperto allo step 2. Non duplicare la matrice di storage dello step 3. Revisione statica e comandi per l'utente, senza esecuzione autonoma.

### 6. Implementare modale e client sequenziale

**Implementato e revisionato staticamente; test, build e validazione BO pendenti.**

- Riutilizzare `ConfirmModal` per la conferma iniziale.
- Creare il contenuto della modale attraverso il template comune Bootstrap, coerente con il CSV, senza riutilizzarne selettori e azioni specifici.
- Mostrare dominio, fase, contatore e barra della fase corrente; successo solo alla fine di tutte le fasi.
- Riutilizzare `ImportBatchSizeCalculator` con minimo uno, massimo iniziale 100 e obiettivo 5.000 ms. Reset a ogni fase, crescita massima ×4, durata nulla gestita.
- Nessuna modifica al calcolatore CSV: nuova istanza a ogni fase e, se durata nulla o fase senza unità, mantenere il limite invece di invocare il calcolo che oggi solleva un errore.
- Misurare la durata della richiesta nel browser, coerentemente con il CSV; calcolare il limite successivo sulle unità effettive e usare sempre l'avanzamento restituito dal server. Non sostituire la misura HTTP con `durationMs` interno al server.
- Una sola richiesta operativa in corso; disabilitare doppio avvio e invii ripetuti. Le protezioni client non sostituiscono quelle server.
- Interruzione: attendere il batch corrente, non inviarne altri, annullare la prenotazione; indicare l'attesa nell'interfaccia.
- Mostrare errori HTTP/JSON e funzionali senza retry indiscriminati né HTML non controllato.
- Rendere traducibili tramite i meccanismi nativi del BO tutti i nuovi testi della modale, etichette, stati, conferme e messaggi di errore generati dal client; riutilizzare le traduzioni esistenti quando appropriate e non ritradurre i messaggi già localizzati dal server.
- Conservare l'arresto sugli errori reali; non introdurre una nuova modalità generale di prosecuzione.
- **Test dello step:** con gli strumenti frontend/UI esistenti creare/aggiornare solo i casi necessari per sequenzialità, interruzione e gestione dell'errore; verificare il dimensionamento solo per logica nuova non coperta dal componente riusato. Niente nuovo framework, mock complessi o test della sola struttura DOM. Revisione statica, comandi e brevi istruzioni manuali per l'utente; nessuna esecuzione autonoma.

### 7. Verificare e chiudere

Verificare che tutti i nuovi testi destinati all’utente BO siano traducibili secondo le convenzioni native (domini, stringhe estraibili, parametri e messaggi lato client), che non siano mostrati dettagli tecnici non appropriati e che le stringhe già tradotte dal server non vengano tradotte nuovamente. Prevedere una verifica manuale in una lingua BO diversa dall’inglese, tenendo conto della disponibilità dei cataloghi di traduzione; nessuna esecuzione autonoma da parte di Codex.

Completare solo le lacune di test realmente necessarie dopo i casi creati/aggiornati negli step 2–6 e svolgere la revisione statica complessiva. Preparare comandi e istruzioni essenziali per flussi BO/CLI, integrazione, regressioni e verifiche funzionali/manuali; l'esecuzione rimane esclusivamente dell'utente. Non presumere che i test dei passi precedenti siano stati eseguiti, non duplicarli né richiedere riesecuzioni senza un rischio concreto.

Registrare test creati/aggiornati e revisione statica separatamente dai comandi forniti ancora da eseguire e dai risultati effettivamente verificati tramite riscontri dell'utente. Nessun test può risultare superato sulla sola base della revisione statica. Esaminare il diff e ogni variazione rispetto alla semantica precedente. Nessuna modifica di lockfile, configurazioni locali o codice estraneo.

Aggiornare roadmap e contesto al completamento di ogni attività. Predisporre una sintesi dei risultati che possa entrare nella PR. Non aprire PR senza relativa autorizzazione. Staging e commit riservati esclusivamente all'utente; nessun push, squash, rebase o amend da parte di Codex.

### 8. Rimuovere la documentazione temporanea

Ultima attività, dopo tutte le verifiche e prima della preparazione definitiva della PR: rimuovere `_contesto/`. Trasferire prima nella sintesi della PR le informazioni necessarie al revisore. Non escludere la directory tramite Git e non rimuoverla durante l'attuale consegna dello step 4.

## Mappa dei file prevista

I prefissi `src/PrestaShopBundle/Resources/views/Admin/Improve/Design/ImageSettings/` e `src/PrestaShopBundle/Resources/config/` sono abbreviati nella tabella soltanto dove indicato.

| Stato | Percorso | Responsabilità |
|---|---|---|
| Creato allo step 4 | `src/Adapter/Image/ThumbnailRegenerationProcessor.php` | Orchestrazione di avvio/fasi/batch/annullamento, senza logica HTTP o framework generico. |
| Creato allo step 3 | `src/Adapter/Image/ThumbnailRegenerationStorage.php` | Pool temporaneo, prenotazione, lock e controllo delle richieste; protezione condivisa con il percorso sincrono. |
| Modifica realizzata allo step 3 | `src/Core/Domain/ImageSettings/Exception/RegenerateThumbnailsException.php` | Codici degli errori del protocollo/stato nella classe base esistente, senza nuove eccezioni. |
| Creati allo step 5 | `src/Core/Domain/ImageSettings/Command/StartThumbnailRegenerationCommand.php`, `RegenerateThumbnailsBatchCommand.php`, `CancelThumbnailRegenerationCommand.php` | Dati scalari delle tre intenzioni; nessun framework di job o modifica del comando completo esistente. |
| Creati allo step 5 | Handler corrispondenti sotto `src/Core/Domain/ImageSettings/CommandHandler/`, con interfacce secondo le convenzioni del dominio | Adapter sottili verso il processore, attributo `AsCommandHandler`, senza chiamate tra handler. |
| Creato allo step 5 | `src/Core/Domain/ImageSettings/QueryResult/ThumbnailRegenerationState.php` | Unico risultato tipizzato a proprietà scalari per risposte di avvio/batch/annullamento, come il pattern di stato dell'importazione; nessuna query aggiuntiva necessaria. |
| Modifica | `src/Adapter/ImageThumbnailsRegenerator.php` | Primitive condivise e metodi completi preservati; errori di cancellazione. |
| Modifica realizzata allo step 4 | `src/Adapter/Product/Image/Repository/ProductImageRepository.php` | Query paginata, conteggio e massimo ID; nessun filtro shop nuovo. |
| Modifica | `src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandler.php` | Lock/prenotazione del flusso completo e propagazione degli errori di cancellazione. |
| Modifica | `src/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsController.php` | Validazione sincrona e azioni AJAX sottili. |
| Modifica | `src/PrestaShopBundle/Resources/config/routing/admin/improve/design/image_settings.yml` | Nuove rotte POST; rotta esistente conservata. |
| Modifica | `src/PrestaShopBundle/Resources/config/services/adapter/image.yml` | Processore, storage, pool e lock; verificare disponibilità nei container necessari. |
| Adeguamento DI previsto | `src/PrestaShopBundle/Resources/config/services/core/domain/image_settings.yml` | Registrare nuovi handler e iniettare esplicitamente la guardia nel gestore completo; autoconfigure già attivo. |
| Eventuale adeguamento DI | `src/PrestaShopBundle/Resources/config/services/adapter/services.yml` | Solo se necessario per l'estrazione del rigeneratore; evitare registrazioni duplicate. |
| Creato allo step 6 | `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts` | Client sequenziale, dimensionamento, rendering e arresto. |
| Modifica | `admin-dev/themes/new-theme/js/pages/image-settings/index.ts` | Collegare conferma e nuovo client, conservando il filtro dei tipi. |
| Creato allo step 6 | `Blocks/regeneration_progress_modal.html.twig` sotto la root viste indicata | Contenuto della modale basato sul template comune. |
| Modifica | `index.html.twig` e `form-regenerate-thumbnails.html.twig` sotto la root viste indicata | Inclusione della modale, URL, testi e dati di collegamento. |
| Test esistente | `tests/Unit/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandlerTest.php` | Verificare flusso completo, errori e protezione concorrente. |
| Nuovi test mirati, percorsi da confermare | Suite unit/integration PHP e suite frontend/UI pertinenti | Primitive reali, cursori, stato, duplicati, validazione, modale e CLI. |

Non prevedere modifiche allo schema database, alla classe CLI, al comando CQRS esistente o al codice CSV. La build dell'asset immagini e l'eventuale aggiornamento del bundle seguono il workflow del repository, da verificare prima di eseguirli.

## Contratti da preservare

- `RegenerateThumbnailsCommand` e interfaccia del relativo gestore; esecuzione completa e sincrona.
- `prestashop:thumbnails:regenerate`: argomenti, opzioni, messaggi e codici d'uscita.
- Firme e utilizzo reale dei metodi pubblici del rigeneratore.
- Selezione per dominio/tipo, ordine dei domini e cancellazione prima della generazione del dominio.
- Formati attivi e supportati, nomi/path, `_thumb`, fitment, qualità, fallback lingua e selezione dei placeholder.
- Generazione dei soli mancanti; nessuna sostituzione progressiva o nuova generazione `2x` implicita.
- Hook resize e watermark, parametri e modalità di invocazione; nessuna filigrana limitata ai soli file appena creati.
- Effetto globale sui file condivisi; non limitare per shop la query delle immagini.

Differenze intenzionali da descrivere nella PR: form invalido rifiutato, cancellazione fallita segnalata, esecuzione concorrente rifiutata, avanzamento e arresto cooperativo nel BO.

## Test automatici previsti

Gli ambiti sotto indicano i comportamenti a rischio, non una matrice obbligatoria di nuovi test. Per ogni modifica selezionare soltanto i casi realmente necessari, preferendo l'aggiornamento di test esistenti; un caso può coprire più comportamenti senza duplicazioni fra livelli. Nessun obiettivo percentuale di copertura. I test degli step 2–4 sono creati/aggiornati e revisionati staticamente; nessun test viene eseguito da Codex.

Applicare KISS, DRY, YAGNI, standard PrestaShop e massimo riutilizzo. Test semplici e facilmente manutenibili su contratti, risultati ed errori osservabili; niente mock eccessivamente articolati, fixture/helper ridondanti o astrazioni di testing superflue. Non modificare API di produzione per accedere a dettagli interni. File e lock reali solo quando indispensabili a verificare il comportamento.

- Batch: avanzamento e conclusione senza saltare o ripetere immagini; unità per immagine e ordine delle fasi preservati.
- File: selezione corretta, generazione dei soli mancanti ed errori di cancellazione rilevati; coprire varianti/placeholder solo dove il refactoring introduce un rischio non già verificato.
- Stato: nessuna elaborazione concorrente o ripetizione distruttiva dopo duplicati/stato incerto; casi di scadenza o perdita dei dati solo se necessari a dimostrare questa garanzia.
- HTTP/client: richieste non autorizzate senza effetti, invii sequenziali, arresto dopo il batch e errore visibile, senza duplicare test dei servizi.
- Compatibilità: percorso sincrono/CLI e hook preservati nei punti effettivamente modificati; nessuna nuova suite completa del comportamento preesistente.

## Consegna delle verifiche e registrazione dello stato

Per ogni step consegnare comandi esatti per i test selezionati, ricavati dalle configurazioni del repository e riferiti a file/filtri reali, con directory di lavoro e prerequisiti. Per eventuali verifiche manuali fornire solo azioni pertinenti e risultato atteso. I comandi per test futuri non ancora definiti saranno indicati durante lo step: non inventarli ora e non eseguirli autonomamente.

Aggiornare i documenti distinguendo: **previsto/non ancora creato**, **creato o aggiornato e revisionato staticamente**, **da eseguire dall'utente**, **eseguito con esito verificato**. Riportare comando, risultato ed evidenza disponibile per gli ultimi; esiti soltanto riferiti vanno qualificati come tali. Lavoro implementato e validazione pendente devono restare distinti. Stato attuale: test degli step 2–4 creati/aggiornati e revisionati staticamente; nessuna esecuzione effettuata.

### Consegna step 2 — implementato, test mirati successivamente superati

File di produzione modificati: `src/Adapter/ImageThumbnailsRegenerator.php`, `src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandler.php`, `src/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsController.php`. Estratte primitive senza cambiare firme complete, ordine delle operazioni o controlli temporali sincroni; corretti form invalido ed errori di cancellazione/lettura directory. Nessun endpoint AJAX o orchestratore batch introdotto.

Test creati: `tests/Unit/Adapter/ImageThumbnailsRegeneratorTest.php` (tre casi con file temporanei, senza resize reale), `tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsControllerTest.php` (form invalido non invia il comando). Test aggiornato: `tests/Unit/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandlerTest.php` (cancellazione fallita impedisce la generazione). Tutti revisionati staticamente, **successivamente superati dall’utente** (vedere validazione automatica).

Eseguire dalla root del repository con PHP e dipendenze installate coerenti con il progetto; configurazione unit esistente, senza avviare un negozio o preparare una nuova suite:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/ImageThumbnailsRegeneratorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandlerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsControllerTest.php
```

Verifiche manuali minime, su installazione di sviluppo e poche immagini: (1) rigenerazione categorie/prodotti con eliminazione disattivata: miniature esistenti conservate, mancanti generate; (2) eliminazione attiva: solo tipi selezionati cancellati/ricreati, originali e altri tipi conservati; (3) POST del form con token CSRF invalido: errore e nessuna elaborazione; (4) destinazione non eliminabile: errore senza falso successo; (5) se presente un modulo watermark, confrontare invocazioni e placeholder con il percorso precedente. Validazione CLI tramite `php bin/console prestashop:thumbnails:regenerate categories 0` e, solo sul campione sacrificabile, stessa chiamata con `--delete`: completamento sincrono e codici d'uscita invariati. Non eseguiti da Codex.

### Consegna step 3 — implementato, test mirati successivamente superati

File creato: `src/Adapter/Image/ThumbnailRegenerationStorage.php`. File modificati: `src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandler.php`, `src/Core/Domain/ImageSettings/Exception/RegenerateThumbnailsException.php`, `src/PrestaShopBundle/Resources/config/services/adapter/image.yml`, `src/PrestaShopBundle/Resources/config/services/core/domain/image_settings.yml`. Nessuna modifica alla CLI, nessun processore di fasi o endpoint AJAX. La protezione è effettiva nei servizi via DI/bus; le chiamate dirette al rigeneratore e le istanze del gestore senza dipendenza opzionale non sono coordinate.

API storage: acquisire il lock e rilasciarlo in `finally`; `start()` prenota; `beginBatch()` salva il marker o restituisce un duplicato (`inProgress=false`, nessun lavoro da ripetere); `completeBatch()` salva progresso/risultato; `cancel()` termina su richiesta del proprietario anche con contesto cambiato. Il processore dello step 4 ora integra queste regole, fingerprint e gestione delle fasi, conservando il lock anche durante gli effetti sulle immagini.

Test creato: `tests/Integration/Adapter/Image/ThumbnailRegenerationStorageTest.php`, quattro casi (esclusione con flock reale; avvio duplicato/risposta batch ripetuta e prenotazione tra richieste; batch incerto non rigiocato; marker non salvabile). Aggiornato il test unit del gestore con un caso che blocca la pipeline sincrona su prenotazione. Tutti revisionati staticamente, **successivamente superati dall’utente** (vedere validazione automatica). Nessun test duplicato per ogni singolo ramo: scadenza, cancellazione e permessi web/CLI restano da validare nel loro contesto funzionale.

Comandi dalla root del repository; PHP e dipendenze del progetto richiesti. Il test di integrazione usa la configurazione/bootstrap integration esistente, quindi l'ambiente di test PrestaShop deve essere configurato come per le altre integration; il caso aggiunto non avvia un kernel né interroga il database, opera su una directory temporanea isolata:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandlerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Image/ThumbnailRegenerationStorageTest.php
```

Verifiche manuali: su installazione di sviluppo, aprire il BO e verificare che la rigenerazione sincrona resti disponibile; controllare la risoluzione del gestore e della dipendenza storage con `php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\RegenerateThumbnailsHandler' --show-arguments`. Durante una rigenerazione CLI ancora attiva, avviare da un altro terminale una seconda `php bin/console prestashop:thumbnails:regenerate products 0`: atteso rifiuto esplicito e codice d'uscita di errore, poi disponibilità dopo il termine della prima. Verificare che gli utenti web/CLI possano usare le stesse directory `var/cache/thumbnail_regeneration/` e che la pulizia delle cache dell'ambiente non le rimuova. Non eseguito da Codex; prenotazione AJAX e relativa scadenza non sono ancora provabili dalla UI prima degli endpoint degli step successivi.

Revisione statica step 3: lock copre lettura/stato/pipeline completa; rilascio in `finally`; marker salvato prima degli effetti; mancato checkpoint non avanza il cursore; cleanup prima del salvataggio terminale; dipendenze senza ciclo; guardia opzionale esplicitamente iniettata da YAML. Cache/lock sono per nodo, senza garanzia distribuita. Nessun caricamento del container, lint, test o verifica funzionale eseguiti. La precedente sospensione prima dello step 4 è superata dalla successiva autorizzazione esplicita.

### Consegna step 4 — implementato, test mirati successivamente superati

File creato: `src/Adapter/Image/ThumbnailRegenerationProcessor.php`. Modificati `src/Adapter/Product/Image/Repository/ProductImageRepository.php` e `src/PrestaShopBundle/Resources/config/services/adapter/image.yml`. Nessuna modifica alle primitive, al comando CQRS completo, al relativo gestore o alla CLI; nessun endpoint/DTO CQRS/client introdotto.

Il processore riceve selezione, dipendente e contesto server esplicito (`ShopConstraint`, shop rappresentativo), riserva e prepara un dominio alla volta, poi esegue cancellazione principale/prodotti, generazione, watermark e placeholder. I cursori restano nel checkpoint server; la risposta scalare distingue fase elaborata e successiva. I futuri handler devono passare il contesto effettivo del server, senza accettarlo come dato arbitrario del browser. Il DTO condiviso e il contratto HTTP rimangono allo step 5.

Riutilizzati storage/lock e tutte le primitive dello step 2, `ShopConfigurationInterface` con fallback e repository esistenti. Aggiunti soltanto i due metodi repository necessari a massimo/conteggio e keyset. Il processore non richiama l'intero comando a ogni batch. Firma core e moduli verificati prima degli effetti; ordine dei tipi verificato per proteggere il cursore placeholder, lingue ordinate per ID. Nessuna scansione o configurazione generica dei moduli.

Test creati e revisionati staticamente, **successivamente superati dall’utente**:

- `tests/Unit/Adapter/Image/ThumbnailRegenerationProcessorTest.php`: quattro casi per ordine cancellazione/generazione/placeholder e replay del risultato, keyset con buchi e totale variato con watermark anche a tipi vuoti, configurazione cambiata prima degli effetti, errore di generazione senza prosecuzione. Include limite zero ricondotto a una unità; nessun resize o modulo reale.
- `tests/Integration/Adapter/Product/Image/Repository/ProductImageRepositoryTest.php`: un caso sulla query reale, con massimo iniziale, pagine senza offset, ID non consecutivi, upload successivo escluso e cancellazione concorrente simulata. Usa il bootstrap/kernel integration esistente e una tabella MySQL temporanea con prefisso casuale; non modifica le tabelle del negozio.

Comandi dalla root, con PHP/dipendenze del progetto; per integration serve l'installazione di test già configurata e un utente MySQL autorizzato a creare tabelle temporanee:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/Image/ThumbnailRegenerationProcessorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Product/Image/Repository/ProductImageRepositoryTest.php
```

Verifica DI prevista (l’utente ha successivamente eseguito il comando senza `--show-arguments`, vedere validazione automatica):

```powershell
php bin/console debug:container 'PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor' --show-arguments
```

Atteso: servizio risolto con storage, rigeneratore, repository prodotti/tipi/lingue, configurazione shop e traduttore; nessun ciclo. Il BO usa ancora il percorso sincrono: prima degli step 5–6 non è possibile verificare dalla modale i nuovi batch. Le verifiche manuali di resize, hook, annullamento UI, cambio shop, tempi reali e cataloghi grandi restano pianificate nei rispettivi step; nessun harness o comando provvisorio aggiunto soltanto per provarle. Le verifiche funzionali rimangono pendenti; esito dei test mirati e registrazione DI riportati nella validazione automatica.

Revisione statica: nessun percorso client usato come filename, nessun filtro shop introdotto, un'unica immagine completata prima del cursore, intera cancellazione del dominio prima della generazione, replay senza effetti, arresto su errori e checkpoint terminale salvato prima della risposta. Limite 1–100 e budget monotono di cinque secondi fra unità; l'errore iniziale prima della prima unità è stato rimosso nel consolidamento sotto. Preparazione e singolo resize/hook possono superare l'obiettivo; totali SQL indicativi e possibile richiesta finale vuota. La logica di adattamento JS resta allo step 6. Nessun test, lint, build o verifica funzionale eseguiti da Codex.

### Consegna del consolidamento degli step 2–4 — test mirati successivamente superati

Otto punti esaminati: esiti e motivazioni nella sezione iniziale dell'analisi tecnica. Nessuna nuova classe o file; codice modificato in `src/Adapter/ImageThumbnailsRegenerator.php`, `src/Adapter/Image/ThumbnailRegenerationStorage.php`, `src/Adapter/Image/ThumbnailRegenerationProcessor.php` e `src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandler.php`. Quattro documenti di contesto aggiornati; nessuna modifica CSV, endpoint o JavaScript.

Primitive condivise con ultimo parametro opzionale dei formati, acquisiti una volta nei metodi completi; append degli errori; controlli directory nel batch; messaggi specifici preservati in batch e sincrono. Firme dei metodi completi, ordine hook, watermark e controlli temporali sincroni conservati. Il generico rimane per gli errori booleani senza dettaglio.

Budget: un solo confronto monotono fra unità, condizionato all'averne già completata una; rimossi i due helper del residuo PHP e l'eccezione specifica prima della prima unità. Nessuna garanzia contro il timeout reale di una singola immagine. Nello step 6 si riutilizzerà il calcolatore CSV con durata browser e unità effettive, senza modificarlo.

Protocollo terminale: `fail()` conserva causa/codice e checkpoint confermato; `cancel()` pulisce gli errori; `response()` impone run, progressivo e stato del record. Un duplicato per progressivo corrente o immediatamente successivo a un terminale restituisce tale stato senza lavoro; non cambia il progressivo confermato. Nessuna deduplicazione storica o ricostruzione dopo cache persa. Con `FilesystemAdapter` la corruzione può diventare miss: continuazione rifiutata, nuovo avvio solo esplicito, prenotazione non garantita dopo perdita del record. Il caricamento delle due liste rimane intenzionalmente invariato: controllarle via `hasItem()` può deserializzarle ugualmente; nessuna ottimizzazione non misurata o nuova persistenza.

**Test aggiornati e revisionati staticamente, successivamente superati dall’utente:**

- `ImageThumbnailsRegeneratorTest`: aggiunti due casi per acquisizione unica dei formati nel percorso completo prodotti e directory persa con skip sincrono preservato; file temporanei, nessun resize reale.
- `RegenerateThumbnailsHandlerTest`: il caso di errore esistente verifica anche il messaggio specifico.
- `ThumbnailRegenerationProcessorTest`: il caso di errore verifica il dettaglio; aggiunti annullamento/duplicati con contatori coerenti e budget già consumato prima della prima immagine, con normale avanzamento di una unità. Quest'ultimo attende intenzionalmente 5,1 secondi nella dipendenza simulata; nessun clock/API di produzione introdotto per il test.
- `ThumbnailRegenerationStorageTest`: esteso arresto anomalo con codice e checkpoint rigiocati; aggiunto payload non deserializzabile su cache filesystem reale temporanea, con continuazione rifiutata. Nessuna modifica alle cache del negozio.

Comandi dalla root; PHP e dipendenze coerenti, ambiente integration PrestaShop configurato per l'ultimo comando (il test storage non interroga il database):

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/ImageThumbnailsRegeneratorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandlerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/Image/ThumbnailRegenerationProcessorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Image/ThumbnailRegenerationStorageTest.php
```

Verifiche manuali dell'utente: su piccolo campione di sviluppo verificare la CLI sincrona (`php bin/console prestashop:thumbnails:regenerate categories 0`), con mancanti generati e messaggi specifici se l'originale è mancante/non leggibile. I controlli fra richieste BO, i tempi di immagini/moduli reali e le risposte HTTP/modale richiedono gli step 5–6 e restano rinviati; nessun harness temporaneo aggiunto. Nel test temporale atteso: una sola immagine elaborata, stato `running`, nessun errore, cursore conservato per la successiva richiesta. Test temporale superato dall’utente; verifiche manuali ancora pendenti.

Commit completato `3bf89c19efd`: `Revisione e semplificazione del backend di rigenerazione delle miniature in batch`. Nessun push, squash o amend da parte di Codex. Fermarsi per revisione prima dello step 5.

## Validazione automatica degli step 2–4 — 11 dicembre 2026

Evidenza: output PowerShell fornito dall'utente, dalla root `D:/cms/Prestashop/_Github/PrestaShop-dev`, dopo il consolidamento `3bf89c19efd` (e aggiornamento documentale sulle traduzioni). Ambiente Windows, PHP 8.5.10, PHPUnit 10.5.63. Codex non ha eseguito i test.

| File di test | Suite | Test | Asserzioni | Durata | Esito |
|---|---|---:|---:|---:|---|
| `ImageThumbnailsRegeneratorTest.php` | Unit | 5 | 16 | 0,323 s | Superato |
| `RegenerateThumbnailsHandlerTest.php` | Unit | 5 | 19 | 0,122 s | Superato |
| `ImageSettingsControllerTest.php` | Unit | 1 | 2 | 0,117 s | Superato |
| `ThumbnailRegenerationProcessorTest.php` | Unit | 6 | 50 | 5,209 s | Superato |
| `ThumbnailRegenerationStorageTest.php` | Integration | 5 | 17 | 0,258 s | Superato |
| `ProductImageRepositoryTest.php` | Integration | 1 | 5 | 38,381 s | Superato |
| **Totale** | | **23** | **109** | | **Nessun errore o fallimento** |

Comandi effettivamente eseguiti dall'utente:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/ImageThumbnailsRegeneratorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandlerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsControllerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/Image/ThumbnailRegenerationProcessorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Image/ThumbnailRegenerationStorageTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Product/Image/Repository/ProductImageRepositoryTest.php
php bin/console debug:container 'PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor'
```

Tutte le sei esecuzioni PHPUnit riportano `OK, but there were issues!` e una deprecazione PHPUnit ciascuna. L'ultimo integration test segnala inoltre 2 deprecazioni dirette, 369 indirette e 7 altre. L'origine non è stata accertata: non attribuirle al core o alla PR senza verifica; non intervenire su codice estraneo alla PR. Non sono emersi fallimenti o errori bloccanti.

La verifica DI conferma la registrazione del servizio `ThumbnailRegenerationProcessor` con `Public: yes`, `Autowired: yes`, `Shared: yes`, `Abstract: no`, `Usages: none` (coerente con gli endpoint non ancora implementati). Il comando eseguito non include `--show-arguments`: non dimostra l'istanziazione effettiva del servizio o la risoluzione di ogni argomento in una richiesta HTTP.

Tutti i test automatici mirati previsti finora sono stati eseguiti; non l'intera suite PrestaShop. Non sono richiesti ulteriori test automatici prima dello step 5 salvo nuovi rischi concreti. Restano da effettuare le verifiche manuali del percorso sincrono BO/CLI (mancanti, cancellazione e rigenerazione, errori di scrittura, esclusione concorrente e accessibilità della cache secondo i casi già previsti), preferibilmente su un piccolo campione di sviluppo prima dello step 5. Verifiche funzionali del batch, HTTP, UI e prestazioni restano previste negli step successivi. Non dichiarare questi esiti manuali come verificati. L'autorizzazione successiva dell'utente riguarda ora gli step 5 e 6; le loro nuove verifiche rimangono separate dagli esiti precedenti.


## Verifiche manuali previste

### Consegna step 5

Creati tre comandi e tre handler/interfacce `StartThumbnailRegeneration`, `RegenerateThumbnailsBatch`, `CancelThumbnailRegeneration`, più `QueryResult/ThumbnailRegenerationState`. Modificati controller immagini, routing immagini, DI del dominio e test controller esistente. Riutilizzati form, bus, contesti server, processore e logger; nessuna modifica alla rigenerazione sincrona o alle primitive.

Nuovi test controller (sei casi alla consegna iniziale) creati/aggiornati e revisionati staticamente, poi adeguati e superati dall'utente dopo la rifinitura; risultati nella sezione iniziale. Comando dalla root, che include anche il precedente caso sincrono interessato dal controller modificato:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsControllerTest.php
php bin/console debug:router admin_image_settings_thumbnail_regeneration_start
php bin/console debug:router admin_image_settings_thumbnail_regeneration_batch
php bin/console debug:router admin_image_settings_thumbnail_regeneration_cancel
php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\StartThumbnailRegenerationHandler' --show-arguments
php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\RegenerateThumbnailsBatchHandler' --show-arguments
php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\CancelThumbnailRegenerationHandler' --show-arguments
```

Handler privati eventualmente inlined: usare `debug:container --show-hidden` per l'ispezione del container; la verifica operativa sarà il comando inviato dal BO. Controlli HTTP e permessi reali a carico dell'utente nello step 6. Messaggi tecnici solo nei log, JSON con stato fallito esplicito e codice non usato come unico indicatore. Nessun test, lint, compilazione container o verifica runtime eseguiti da Codex. Commit dedicato dello step 5, poi working tree pulito prima del 6.

### Consegna step 6 — test superati, build e verifica BO pendenti

Creati `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts`, `admin-dev/themes/new-theme/tests/pages/image-settings/thumbnail-regenerator.spec.js` e `src/PrestaShopBundle/Resources/views/Admin/Improve/Design/ImageSettings/Blocks/regeneration_progress_modal.html.twig`. Modificati l'entry `js/pages/image-settings/index.ts`, `form-regenerate-thumbnails.html.twig` e `index.html.twig` della pagina immagini, oltre ai quattro documenti di contesto. Nessuna modifica PHP, CSV, dipendenze, configurazione webpack o asset compilati nello step 6.

Riutilizzati conferma, template Bootstrap comune come nel CSV, `EventEmitter`, jQuery AJAX e `ImportBatchSizeCalculator` invariato. Eventi del client separano la sequenza di richieste dal rendering, senza nuova classe di presentazione o framework. Quattro test Mocha semplici su sequenzialità/doppio avvio/arresto, errore applicativo con codice zero, adattamento sulle unità effettive con durata zero/reset di fase, rete senza retry. Nessun test DOM artificiale o nuova dipendenza. Creati e revisionati staticamente, poi superati dall'utente come registrato nella sezione iniziale.

**Comandi frontend**, da `D:/cms/Prestashop/_Github/PrestaShop-dev/admin-dev/themes/new-theme`, con Node/npm compatibili e dipendenze del lockfile già installate (se mancanti, installarle con `npm ci`; Codex non le ha modificate):

```powershell
$env:NODE_ENV = 'test'
$env:TS_NODE_FILES = 'true'
node node_modules/mocha/bin/mocha.js --require ts-node/register --require tsconfig-paths/register --reporter spec tests/pages/image-settings/thumbnail-regenerator.spec.js
```

`TS_NODE_FILES` carica anche i tipi globali del progetto per `window.$`. Per compilare gli asset nella stessa directory:

```powershell
npm run build
```

Build standard del tema: l'entry `image_settings` esiste già e include il nuovo client tramite import. Non suggerire una build parziale che, con il `CleanWebpackPlugin` presente, possa rimuovere gli altri bundle. Bundle generati non modificati da Codex; senza build l'interfaccia installata può continuare a usare il JavaScript precedente. Ricaricare senza cache il browser dopo la compilazione.

**PHP, rotte, servizi e cache**, dalla root: test controller e ispezioni dello step 5 eseguiti positivamente dall'utente; comandi conservati come riferimento. Il comando unit comprende anche il precedente caso sincrono del controller; gli altri cinque file già validati negli step 2–4 non sono stati modificati e non viene richiesta una loro riesecuzione senza nuovi rischi. Per la cache scegliere l'ambiente effettivamente usato dal BO:

```powershell
php bin/console cache:clear --env=dev
# In alternativa, se il BO usa prod:
php bin/console cache:clear --env=prod --no-debug
php bin/console debug:router admin_image_settings_regenerate_thumbnails
php bin/console debug:container 'PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor' --show-arguments
```

Non eseguiti da Codex: test PHP/JS, lint, build, cache clear, comandi Symfony e verifiche funzionali. I 23 test/109 asserzioni precedenti restano un esito del codice consolidato, non una validazione del nuovo HTTP/client. Nessun caso E2E della libreria esterna `@prestashop-core/ui-testing` modificato: verificare nello step 7 l'eventuale adeguamento dei page object alla modale; la libreria non è installata nel workspace UI esaminato. I test Mocha aggiunti non ne dipendono.

**Procedura pratica BO**, su installazione di sviluppo e campione limitato:

1. Dopo cache/build, aprire **Design > Image Settings**, selezionare dominio/tipo e lasciare eliminazione su No. Confermare: una sola modale, campi temporaneamente disabilitati, fase/dominio e contatore aggiornati. Solo il successo finale mostra il messaggio positivo; chiusura disponibile al termine e form ripristinato, con selezione iniziale dopo successo.
2. Nel pannello **Network > Fetch/XHR**, filtrare `regenerate-thumbnails`: POST `start`, poi `batch` senza sovrapposizioni. Verificare `sequence` crescente dal server, `limit` iniziale 1, mai oltre 100, reset a 1 al cambio fase; confrontare `batchCount` effettivo e durata browser per l'adattamento. Preparazione/fasi vuote non devono generare divisioni per zero o errori del calcolatore.
3. Rimuovere una miniatura del campione mantenendo l'originale: con eliminazione No deve essere ricreata, lasciando intatte le altre. Con eliminazione Sì, osservare cancellazione completa del dominio prima della generazione e conservazione di originali/altri tipi. Verificare formati configurati e placeholder.
4. Su lavoro sufficientemente lungo, premere **Stop** durante un batch: messaggio di attesa, nessuna nuova richiesta operativa finché non termina quella corrente, poi `cancel`; nessun HTTP abort o rollback. Se tutte le fasi erano già concluse, il risultato può essere successo. Le modifiche già eseguite restano; una ripresa con No non aggiorna eventuali vecchie miniature lasciate da una cancellazione incompleta.
5. Durante il run tentare doppio invio e avvio da una seconda scheda: niente duplicazioni locali, HTTP 409 dalla seconda esecuzione e nessuna elaborazione parallela autorizzata. Sul batch corrente duplicato, il server restituisce il risultato salvato senza immagini; progressivi più vecchi/fuori sequenza sono rifiutati.
6. Verificare token CSRF alterato, profilo senza update e demo mode: 403 JSON, nessuna scrittura. Limite fuori intervallo/form invalido: 422; run perso: 410. Su originale mancante o errore di scrittura: nessun falso successo, messaggio localizzato, dettagli nei log. Simulare rete offline: nessun retry; non dichiarare l'annullamento confermato. La prenotazione incerta può restare per 15 minuti.
7. Provare una lingua BO diversa dall'inglese: conferma, fasi, etichette, stati ed errori devono passare dalle traduzioni native. Nuove stringhe possono richiedere cataloghi aggiornati; non ritradurre lato client quelle già localizzate dal server. Con modulo watermark attivo verificare invocazioni e disponibilità delle immagini generate.
8. Verificare filtro tipi immagine, impostazioni e grid già presenti. Con JavaScript disabilitato il form mantiene il POST sincrono esistente; la CLI continua con `php bin/console prestashop:thumbnails:regenerate categories 0`. Per il multistore, cambiare contesto in un'altra scheda: il batch deve arrestarsi sul contesto cambiato, mentre l'annullamento del proprietario resta indipendente dal contesto.

Limiti confermati: singola immagine/hook oltre cinque secondi possibile, cache/lock per nodo, liste interamente deserializzate e perdita dello stato senza ripresa precisa. Non aggiunti retry, polling, worker o persistenza. Commit separato dello step 6; fermarsi per la revisione dell'utente senza iniziare 7–8.

Eseguite dall'utente, non da Codex. L'elenco è un riferimento dei rischi: selezionare durante lo step soltanto le verifiche pertinenti, evitando una matrice esaustiva se i test esistenti o altri riscontri sono già sufficienti.

- Rigenerazione di un dominio e di tutti, tipo singolo e tutti i tipi, eliminazione sì/no.
- Catalogo sufficientemente grande da produrre più batch in cancellazione, generazione e filigrana.
- JPG con qualità/configurazioni diverse, formati aggiuntivi, categorie con `_thumb`, lingue con e senza originale placeholder.
- Arresto in ciascuna fase, chiusura del browser, nuova apertura e scadenza della prenotazione.
- Errore di rete dopo un batch, errore di scrittura/cancellazione e originale mancante: nessun falso successo o retry distruttivo.
- Due schede, due dipendenti, BO contro CLI; messaggi comprensibili e nessuna elaborazione parallela autorizzata.
- Multistore: cambio contesto durante il processo, file condivisi, configurazioni differenti e moduli watermark.
- Modulo reale su `actionOnImageResizeAfter` e watermark: nomi definitivi, parametri e numero di invocazioni.
- CLI completa con e senza `--delete`, controllo dei codici d'uscita e della semantica sincrona.
- Permessi comuni dei file cache/lock quando utente CLI e web sono diversi; costruzione diretta del gestore con la firma precedente e controllo che la DI inietti realmente la guardia.
- Pulizia cache dell'ambiente durante il processo: verificare collocazione e comportamento dello stato/lock.

## Rischi e criteri di accettazione

Il processo deve coprire tutte le fasi senza ripetere operazioni complete a ogni richiesta, rispettare la selezione storica e non generare successo in presenza di errori reali. Duplicati completati non devono ripetere effetti; arresti incerti non devono essere presentati come riprendibili senza rischi.

Restano limiti dichiarati: indisponibilità FO dopo cancellazione, ripresa incompleta se la cancellazione si interrompe, file parziali saltati da `file_exists()`, singola chiamata GD/hook costosa, memoria delle liste, modifiche concorrenti esterne e infrastruttura multi-nodo non automaticamente coordinata. Non risolverli ampliando silenziosamente lo scope: registrare evidenze e concordare eventuali interventi successivi.
