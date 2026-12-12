# Test e verifiche della rigenerazione delle miniature

Unica fonte per checklist, comandi, coperture ed esiti. Principi di testing in [01_CONTEXT.md](01_CONTEXT.md), decisioni in [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md), funzionamento in [99_FUNZIONAMENTO_RIGENERAZIONE.md](99_FUNZIONAMENTO_RIGENERAZIONE.md).

**Legenda:** **N** = necessario per chiudere lo step 7; **C** = necessario solo se ricorre la condizione indicata; **F** = facoltativo, non blocca la chiusura. `[x]` indica un riscontro confermato, `[ ]` un esito non ancora confermato. Se una prova è già stata svolta sulla versione pertinente, registrarne l'esito senza ripeterla. Una copertura automatica non certifica una prova manuale equivalente.

**Riscontro storico della centralizzazione:** risultati confermati dall'utente nella richiesta di centralizzazione. Le ultime quattro esecuzioni allora documentate comprendono **51 test superati: 32 PHP con 165 asserzioni e 19 frontend**. Non sono l'intera suite né un totale da sommare ai risultati storici sotto e non certificano le versioni successive. Warning e deprecation comunicati sono non bloccanti. Codex non ha eseguito test, build o verifiche funzionali durante questa riorganizzazione.

**Aggiornamento del 12 dicembre 2026:** [review indipendente](06_CODE_REVIEW_2026-12-12.md) conclusa sull'intervallo `61a8cbef88aaecd49b7317a0add100785577ebf5` → `fab052f6d4d2625b55c9ce486865af199b1e6a28`. Quattro interventi approvati e successivamente implementati in sequenza; nessuna nuova esecuzione. Le integrazioni qui sotto prevalgono sulle precedenti dichiarazioni di sufficienza della copertura per gli scenari interessati. Le sezioni storiche restano conservate con i relativi riferimenti temporali.

- [ ] **N — Chiusura step 7:** raccogliere gli esiti delle voci N ancora aperte e delle sole C applicabili, comprese le integrazioni del 12 dicembre; riepilogare eventuali limiti accettati. Le conferme storiche riguardano le versioni allora eseguite: i nuovi casi sono implementati e revisionati staticamente, ma non eseguiti e restano pendenti build aggiornata e prove funzionali/integrative. La rimozione finale di `_contesto/` appartiene allo step 8.

## Validazione degli interventi della review indipendente del 12 dicembre 2026

**Avanzamento I4 e chiusura dell'implementazione:** caso automatico `testAllDomainsReplaceListsAndResetProgressWithoutReplayingEffects` aggiunto a `ThumbnailRegenerationProcessorTest`; ispeziona ordine dei cinque domini, liste distinte, reset completo, contatori/totali, fase confermata/successiva, duplicati e cleanup terminale. Nessuna modifica di produzione per I4. I1–I4 implementati e revisionati staticamente; tutte le esecuzioni automatiche e le prove reali restano da eseguire dall'utente. Non chiusi step 7 né avviato step 8.

**Avanzamento I3:** aggiunto `testFailedCompletionKeepsMarkerAndDoesNotReplayImageEffects` in `ThumbnailRegenerationStorageTest`, con due casi: checkpoint intermedio e terminale dopo cleanup. Usa pool filesystem e flock reali con un mock delegante che rifiuta il solo salvataggio finale; attraversa il processore e verifica eccezione, marker e ultimo checkpoint su disco, nuove istanze, `PROCESS_INTERRUPTED`, risultato terminale e una sola invocazione della primitiva. Nessun cambiamento di produzione. Revisione statica completata; test non eseguito. Il comando dello storage già sotto copre anche questi casi, senza nuove esecuzioni duplicate.

**Avanzamento I2:** estrazione e revisione statica dell'intera catena HTTP completate. Test batch trasferiti a `ThumbnailRegenerationControllerTest.php`, test sincrono conservato in `ImageSettingsControllerTest.php`; aggiunti i soli casi funzionali CSRF/demo per tutte e tre le azioni. Nessun test eseguito. La checkbox del confronto statico è chiusa per la sola ispezione; copertura da eseguire e richieste HTTP reali restano aperte. I comandi correnti sotto includono entrambi i controller, senza sostituire i risultati storici.

**Avanzamento I1:** produzione e copertura implementate e revisionate staticamente, non eseguite. `ThumbnailRegenerationProcessorTest` mantiene il caso singolo aggiornando il contatore delle immagini esaminate; aggiunge due casi parametrizzati (non prodotto con domini successivi e prodotti con keyset/ultima richiesta vuota) con immagini valide attorno a due immagini fallite, eliminazione preventiva, duplicati e diagnostica limitata; aggiunge il caso di eccezione immediatamente interrompente. Usare il comando del processore già presente in «Test automatici PHP», senza una seconda esecuzione per lo stesso file. Le checkbox N restano aperte fino agli esiti dell'utente.

Stato corrente: scenari implementati o adeguati e revisionati staticamente; nessuna nuova esecuzione o build. Gli ID I1–I4 rimandano alle sole checkbox di implementazione del documento 06. Qui sono registrati i requisiti di validazione; le attività restano da eseguire dopo l'implementazione e soltanto con autorizzazione. Step 7 aperto; step 8 non avviato.

- [ ] **N — I1, generazione con errore intermedio:** coprire immagini valide prima e dopo un originale mancante/vuoto o corrotto, su più batch, includendo il caso con eliminazione preventiva. Verificare che le immagini valide successive vengano elaborate, il cursore avanzi sulle unità esaminate e il risultato a fine generazione sia fallito senza watermark, placeholder o domini successivi. La segnalazione dell'errore deve sopravvivere fra batch senza falso successo o replay. Lock, persistenza, contesto e cancellazione restano errori immediatamente interrompenti. L'attuale caso con una sola sorgente non copre la regressione.
- [ ] **N — I3, salvataggio finale fallito:** salvare correttamente il marker iniziale, simulare effetti già avvenuti e far fallire esclusivamente il salvataggio di `completeBatch()`. Verificare propagazione dell'errore e assenza di risposta positiva; tramite una nuova istanza dello storage sullo stesso stato persistito, verificare permanenza del marker, rifiuto con `PROCESS_INTERRUPTED` e nessuna riesecuzione degli effetti. Non confondere questo caso con il test già esistente del marker iniziale non salvabile.
- [ ] **N — I4, transizioni server fra domini:** aggiungere un caso del processore con selezione `all` che attraversi più domini e verifichi ordine, cambio dominio, reset di cursore/contatori, sostituzione delle liste e completamento finale. Verificare che il checkpoint elaborato resti distinto da `nextDomain/nextPhase` e che un duplicato non ripeta gli effetti al confine fra domini. Il cambio dominio simulato nel test frontend non sostituisce questa copertura server.
- [x] **N — I2, confronto statico dell'intera catena del controller:** confrontare l'estrazione con l'HEAD esaminato e con i pattern core indicati nel documento 06: rotte, discovery/DI e risoluzione argomenti, attributo/listener di sicurezza, demo/CSRF prima del dispatch, validazione, contesti server, proprietà sotto lock, traduzioni/logger core e risposta. Conservare nomi/path/POST, `AdminImages`, azione e rotta sincrone, codici/payload, dettagli tecnici privati e metadato annullabile del solo conflitto start previsto.
- [ ] **N — I2, copertura automatica funzionale del controller estratto:** applicare al nuovo destinatario le asserzioni pertinenti già esistenti, preservando la verifica del percorso sincrono originale; integrare soltanto eventuali lacune concrete emerse dal confronto. Nessuna riorganizzazione, deduplicazione o pulizia dei test è richiesta per fini qualitativi.
- [ ] **N — I2, catena HTTP reale dopo l'estrazione:** nella sessione BO già prevista verificare che start/batch/cancel siano risolti sul controller registrato; con CSRF valido un profilo senza update deve essere rifiutato, e con update un token alterato deve essere rifiutato, in entrambi i casi senza dispatch operativo o effetti. Confermare il percorso autorizzato, validazione e conflitto con run precedente; risposte e notifiche devono conservare status e payload previsti. Riutilizzare la prova demo condizionale e i controlli multistore/proprietà pertinenti; le chiamate dirette con mock non certificano gli attributi di sicurezza. Non duplicare la sessione BO già necessaria.
- [ ] **N — Esecuzioni mirate dopo gli interventi:** registrare gli esiti dei test del processore, dello storage e del controller interessati. Usare i comandi correnti nella sezione «Test automatici PHP», che ora comprende anche `ThumbnailRegenerationControllerTest.php`; eseguire sia il nuovo test batch sia quello del controller sincrono rimasto nel file originale. Estendere le riesecuzioni solo per ulteriori modifiche o rischi concreti. Le verifiche frontend/build già aperte e la prova CLI minima restano valide, senza aggiungere duplicazioni.

La prova manuale estesa di tutte le combinazioni resta facoltativa; non sostituisce i tre nuovi scenari automatici. Prestazioni/stress restano condizionali alle anomalie osservate e ai limiti dichiarati, senza affermazioni di efficacia misurata sui grandi cataloghi. Nessuna verifica di questa sezione risulta conclusa dalla sola riorganizzazione documentale.

**Esecuzioni consolidate ancora necessarie:** i quattro file PHP correnti elencati sotto e `ImageThumbnailsRegeneratorTest.php` (comando già nella sezione storica di riferimento, richiesto dai refactoring backend), ciascuno una sola volta; test frontend mirato, build/asset e sessione BO/CLI già previsti. Non è richiesta una nuova esecuzione del repository keyset o dell'handler sincrono per le sole modifiche I1–I4. Il confronto statico I2 è concluso; test e prove reali restano aperti. Il comando aggiunto per il controller batch non implica un esito positivo.

## Verifiche dei cinque refactoring iniziali

11 dicembre 2026: implementati i cinque interventi di `05_REFACTORING_2026-12-11.md`. Revisione statica complessiva delle modifiche: blocco UI trasferito integralmente, grid e ordine di inizializzazione conservati; nei tre PHP e nel client sequenziale cambiano soltanto commenti/PHPDoc/JSDoc. Controllati diff, import, listener, UTF-8/LF e newline finale. Nessun test, build o verifica funzionale eseguito da Codex; step 7 aperto e step 8 non avviato.

Le sole verifiche da effettuare sulla versione rifattorizzata sono:

- [ ] **N — Build standard e asset BO aggiornati:** usare i comandi già presenti in «Build e asset», per includere il nuovo modulo locale nel bundle `image_settings`.
- [ ] **N — Sessione BO mirata sulla UI trasferita:** filtro dominio/tipi e grid; conferma iniziale, progresso e cambio fase/dominio; Stop/chiusura; reset dopo successo, Stop ed errore; conflitto del run precedente, rifiuto/chiusura/conferma e notifiche senza riaprire il progresso; controlli del form e `beforeunload` durante e dopo l'operazione. Riutilizzare azioni ed esiti attesi delle voci BO già sotto, senza duplicare le prove nella stessa sessione.

Non occorre ripetere le suite PHP né `thumbnail-regenerator.spec.js`: la logica PHP e del trasporto non cambia e questi test non coprono il DOM estratto. Non servono nuove verifiche DI, rotte, CLI, sicurezza HTTP o pulizia cache Symfony per questo refactoring. Le precedenti verifiche ancora aperte restano tali, senza nuovi obblighi backend.

## Verifiche dei nove refactoring successivi

Questa sezione aggiorna gli obblighi della sola estrazione iniziale sopra; i risultati storici restano riferiti alle versioni allora eseguite. Nessun test/build eseguito da Codex. Step 7 aperto e step 8 non avviato.

### Gruppo 1 — Frontend

Implementati i cinque interventi frontend. Revisione statica: un solo ciclo di conferma; azione dopo chiusura, guardie dei doppi invii e listener locali conservati; reset/attesa/progresso, ARIA e notifiche coerenti; messaggi con stesse precedenze e fallback. Tabella dei listener con gli stessi tre casi e le stesse asserzioni; nessun nuovo test aggiunto. Controllati diff, UTF-8/LF e newline finale.

- [ ] **N — Rieseguire `thumbnail-regenerator.spec.js`** con il comando della sezione «Test automatici frontend»: è cambiata la normalizzazione dei messaggi e sono stati consolidati tre casi del test.
- [ ] **N — Build standard e asset BO aggiornati**, con i comandi già sotto.
- [ ] **N — Sessione BO mirata:** conferma iniziale e del run precedente (assenso, rifiuto, chiusura, risposte rapide), nessun doppio invio o riavvio implicito; reset dopo successo/Stop/errore, cambio fase/dominio, totale zero, contatori e ARIA; filtro tipi, form, notifiche e `beforeunload`. Riutilizzare le azioni e gli esiti attesi delle voci BO esistenti, senza ripeterli nella stessa sessione.

Nessuna ripetizione PHP richiesta dal solo gruppo frontend.

### Gruppo 2 — Backend

Implementati i tre interventi backend. Revisione statica: il predicato coincide con le sole fasi SQL raggiungibili nel ciclo di avanzamento; totale zero, query fino all'esaurimento e watermark senza moduli conservati. `failAndThrow()` mantiene cleanup → salvataggio → eccezione, senza mascherare errori di persistenza. Le guardie iniziali preservano short-circuit, errori, ordine dei formati e timeout dopo ogni modulo, anche non invocabile; generazione non prodotto e firme pubbliche invariate. Controllati diff, UTF-8/LF e newline finale. Nessun test modificato o eseguito.

- [ ] **N — Rieseguire `ThumbnailRegenerationProcessorTest`, `ThumbnailRegenerationStorageTest` e `ImageThumbnailsRegeneratorTest`**, con i tre comandi PHP già nelle rispettive sezioni sotto: classificazione/fine fase e replay, fallimento persistito/marker, generazione dei mancanti e compatibilità sincrona.
- [ ] **N — Percorso reale batch e CLI minimo**, riutilizzando la sessione BO e il comando CLI già previsti: osservare preparazione, cambio fase, Stop e completamento su campione limitato. Nessuna matrice aggiuntiva di domini/formati; watermark reale resta condizionale alla disponibilità del modulo.

Non occorrono nuove verifiche DI/rotte o del repository keyset per questo gruppo.

### Gruppo 3 — Controller

Implementato l'intervento sui payload degli errori. Revisione statica: schema, codici applicativi e HTTP, messaggi e log conservati; ID annullabile opzionale deciso soltanto per start/conflitto; il risultato completo del processore non attraversa la nuova factory. Traduzioni letterali ancora nei chiamanti; firme pubbliche invariate. Controllati diff, UTF-8/LF e newline finale. Nessun test modificato o eseguito.

- [ ] **N — Rieseguire `ImageSettingsControllerTest`**, con il comando PHP già sotto: form/CSRF, mapping e priorità dei codici, dettagli privati non esposti e metadato del solo conflitto start.
- [ ] **N — Riscontro HTTP nel BO:** nella sessione già prevista osservare errore di validazione/CSRF e conflitto con run precedente; schema e status coerenti, `cancellableRunId` soltanto dove previsto, nessun falso successo. Non ripetere tutte le permutazioni coperte dalla suite.

Il riepilogo delle esecuzioni necessarie per i tre gruppi è quindi: suite frontend mirata, build standard, tre test PHP backend e test controller, più le prove BO/CLI già indicate. Nessuna esecuzione di Codex e nessun nuovo obbligo su DI, rotte o installazione dipendenze.

## Test automatici PHP

### Ultime esecuzioni confermate

Fonte: risultati, comandi e durate delle ultime esecuzioni forniti dall'utente. I comandi sono riportati sotto; per il test Storage sono confermati anche PHP 8.1.25 e PHPUnit 10.5.63.

- [x] **N — `ThumbnailRegenerationProcessorTest`: 6 test, 56 asserzioni, 5,264 s.** Una deprecation PHPUnit non bloccante. Include le correzioni successive alla revisione globale.
- [x] **N — `ImageSettingsControllerTest`: 19 test, 78 asserzioni, 0,169 s.** Una deprecation PHPUnit non bloccante. Include la risposta di conflitto con run annullabile.
- [x] **N — `ThumbnailRegenerationStorageTest`: 7 test, 31 asserzioni, 0,401 s.** PHP 8.1.25, PHPUnit 10.5.63; una deprecation PHPUnit non bloccante. Include proprietà e protezione dalla sostituzione del run.

Totale delle tre esecuzioni: **32 test PHP e 165 asserzioni**, nessun fallimento comunicato. Warning/deprecation non bloccanti già comunicati; non attribuirne l'origine alla PR senza evidenze.

Comandi correnti dalla root `D:/cms/Prestashop/_Github/PrestaShop-dev`, con PHP e dipendenze coerenti già disponibili. Per I1–I4 eseguire i quattro file sotto una sola volta ciascuno; i risultati storici sopra non ne attestano il successo attuale:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/Image/ThumbnailRegenerationProcessorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsControllerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/PrestaShopBundle/Controller/Admin/Improve/Design/ThumbnailRegenerationControllerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Image/ThumbnailRegenerationStorageTest.php
```

Il test storage usa cache filesystem e flock reali in una directory temporanea isolata, senza interrogare il database; richiede comunque l'ambiente previsto dal bootstrap integration. Non serve rieseguire questi file senza ulteriori modifiche o rischi concreti.

### Verifiche precedenti conservate

Fonte: output PowerShell fornito dall'utente l'11 dicembre 2026 dopo `3bf89c19efd`; Windows, PHP 8.5.10, PHPUnit 10.5.63. Le versioni storiche dei tre test poi modificati non sostituiscono gli ultimi risultati.

| File | Suite | Test | Asserzioni | Durata | Esito storico |
|---|---|---:|---:|---:|---|
| `ImageThumbnailsRegeneratorTest.php` | Unit | 5 | 16 | 0,323 s | Superato |
| `RegenerateThumbnailsHandlerTest.php` | Unit | 5 | 19 | 0,122 s | Superato |
| `ImageSettingsControllerTest.php` | Unit | 1 | 2 | 0,117 s | Superato; esito successivamente aggiornato |
| `ThumbnailRegenerationProcessorTest.php` | Unit | 6 | 50 | 5,209 s | Superato; esito successivamente aggiornato |
| `ThumbnailRegenerationStorageTest.php` | Integration | 5 | 17 | 0,258 s | Superato; esito successivamente aggiornato |
| `ProductImageRepositoryTest.php` | Integration | 1 | 5 | 38,381 s | Superato |
| **Totale storico** | | **23** | **109** | | Nessun errore o fallimento |

- [x] **Già sufficiente — Primitive, handler sincrono e repository:** i tre file non successivamente modificati mantengono gli esiti storici; non richiedere una nuova esecuzione per le sole modifiche UI.
- [x] **Storico dopo `eb7c31cdd69`:** controller con 15 test e 57 asserzioni; gli altri cinque file PHP non rieseguiti. Riepilogo delle ultime esecuzioni di allora: 37 test PHP e 164 asserzioni. Sono versioni precedenti ai risultati attuali, non una nuova suite cumulativa.

Comandi degli altri tre file, dalla root, conservati come riferimento senza obbligo di riesecuzione:

```powershell
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Adapter/ImageThumbnailsRegeneratorTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Unit/phpunit.xml tests/Unit/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandlerTest.php
php -d date.timezone=UTC vendor/phpunit/phpunit/phpunit -c tests/Integration/phpunit.xml tests/Integration/Adapter/Product/Image/Repository/ProductImageRepositoryTest.php
```

Il test repository richiede MySQL/ambiente integration e permesso di creare tabelle temporanee: usa una tabella con prefisso casuale, non modifica quelle del negozio. Le unit delle primitive non effettuano resize reali. Il caso temporale del processore attende intenzionalmente circa 5,1 secondi, senza clock/API di produzione introdotti per il test.

**Warning storici:** ciascuna delle sei esecuzioni iniziali riportava `OK, but there were issues!` con una deprecazione PHPUnit; il test repository riportava anche 2 deprecazioni dirette, 369 indirette e 7 altre. Il controller dopo `eb7c31cdd69` riportava una deprecazione PHPUnit. Origine non accertata; nessun fallimento bloccante, nessuna correzione fuori scope richiesta.

### Copertura utile a evitare prove duplicate

- [x] **Primitive/handler:** selezione e cancellazione dei file, generazione dei mancanti, cancellazione fallita e form invalido; formati acquisiti una volta, directory persa e messaggi specifici preservati.
- [x] **Processore/repository:** ordine cancellazione-generazione-placeholder, filigrana anche con tipi vuoti, cursori keyset con buchi e totale variato, upload oltre il massimo esclusi, configurazione cambiata, errore di scrittura, checkpoint terminali/duplicati e budget cooperativo; due placeholder con una sola risoluzione della lingua predefinita.
- [x] **Storage:** esclusione con lock reale, prenotazione fra richieste, duplicato completato, batch incerto non rigiocato, marker non salvabile e payload cache non deserializzabile; ID annullabile solo al proprietario, assente nel conflitto fisico/guardia sincrona; cancel estraneo rifiutato, idempotenza e conferma A incapace di annullare B.
- [x] **Controller:** CSRF prima del dispatch, form/limite invalidi, stato fallito anche con codice zero, mapping delle fasi e priorità dei codici, dettagli tecnici non esposti, run perso, cancel senza contesto shop, impiegato ricavato dal server; metadato annullabile esposto solo per il conflitto start previsto.

Queste coperture non richiedono una matrice manuale equivalente. Non dimostrano da sole resize reali, browser, attributi di sicurezza HTTP, permessi filesystem dell'installazione o moduli reali.

## Test automatici frontend

- [x] **N — `thumbnail-regenerator.spec.js`: 19 test superati in 35 ms**, ultimo risultato confermato dall'utente. Warning Node.js `MODULE_TYPELESS_PACKAGE_JSON` non bloccante. Le 165 asserzioni riguardano esclusivamente i test PHP.
- [x] **Storico dopo `eb7c31cdd69`:** 4 test superati in 45 ms. Sommando le ultime esecuzioni di allora: 41 test complessivi, con 164 asserzioni PHP. Riepilogo storico sostituito dalle ultime quattro esecuzioni per i file aggiornati.
- [x] **Copertura confermata:** sequenzialità/doppio avvio, Stop dopo il batch corrente, stato fallito con codice zero, adattamento sulle unità reali/durata zero/cambio fase e dominio, rete senza retry; conflitto annullabile solo se valido, nessuna richiesta automatica, cancel esplicito con run esatto/CSRF, doppio cancel/start bloccato, errori 403/409/410/502 senza falso successo, ripristino dopo errori dei listener iniziali di start/cancel e risposta cancel riferita ad altro run o ancora attiva.

Da `D:/cms/Prestashop/_Github/PrestaShop-dev/admin-dev/themes/new-theme`, con Node/npm e dipendenze compatibili già disponibili:

```powershell
$env:NODE_ENV = 'test'
$env:TS_NODE_FILES = 'true'
node node_modules/mocha/bin/mocha.js --require ts-node/register --require tsconfig-paths/register --reporter spec tests/pages/image-settings/thumbnail-regenerator.spec.js
```

`TS_NODE_FILES` carica anche i tipi globali di `window.$`. Il warning Node.js era presente anche nell'esecuzione storica; nessuna modifica a `package.json` richiesta. I test usano il trasporto jQuery simulato, senza DOM artificiale o nuove dipendenze; reset della modale, notifiche e dialogo del browser richiedono le prove BO sotto.

## Build e asset

- [ ] **N — Build standard del tema dopo le ultime modifiche**, oppure registrazione di un'esecuzione già effettuata su quella versione. Nessun esito di build confermato nei riscontri disponibili.
- [ ] **N — Asset aggiornati nel BO:** ricaricare senza cache e verificare che sia caricato il bundle corrente; i problemi UI osservati dimostrano una prova BO, non certificano la build dell'ultima versione.
- [ ] **C — Pulizia cache Symfony dell'ambiente usato dal BO**, se necessaria per rendere effettive modifiche PHP/Twig/rotte. Non ripeterla per ogni modifica esclusivamente TypeScript.

Dalla directory del tema indicata sopra, rimuovere prima dalla sessione PowerShell le variabili d'ambiente impostate per Mocha:

```powershell
Remove-Item Env:NODE_ENV -ErrorAction SilentlyContinue
Remove-Item Env:TS_NODE_FILES -ErrorAction SilentlyContinue
npm run build
```

L'entry `image_settings` esiste già; non sono richieste nuove configurazioni webpack. Usare la build standard: una build parziale con il `CleanWebpackPlugin` presente può rimuovere gli altri bundle. Dipendenze già installate; `npm ci` solo se mancanti, non come verifica da ripetere.

Per la cache, dalla root, scegliere una sola alternativa coerente con il BO:

```powershell
php bin/console cache:clear --env=dev
# In alternativa, per il BO in prod:
php bin/console cache:clear --env=prod --no-debug
```

## Verifiche funzionali nel Back Office

### Minimo necessario per chiudere lo step 7

Eseguire su un campione di sviluppo limitato ma sufficiente a produrre più batch. Un'unica sessione può chiudere più voci; non ripetere le stesse prove su tutte le combinazioni di entità, tipi e formati. Spuntare le sottovoci man mano che sono confermate e la voce principale solo al loro completamento.

- [ ] **N — Rigenerazione reale:** un caso prodotti e uno non prodotto, comprendendo eliminazione sì/no senza richiedere tutte le combinazioni.
  - [ ] Completamento del caso prodotti.
  - [ ] Completamento del caso non prodotto.
  - [ ] Senza eliminazione, ricreazione di una miniatura rimossa conservando le altre.
  - [ ] Con eliminazione, cancellazione prima della generazione dell'entità.
  - [ ] Originali e tipi non selezionati conservati; immagini/placeholder nei formati configurati utilizzabili.
  - [ ] Successo mostrato soltanto a fine esecuzione.
- [ ] **N — Progresso e Stop ordinario.**
  - [ ] Una sola richiesta operativa alla volta, fase/dominio e contatori coerenti.
  - [ ] Limite iniziale 1, mai oltre 100 e reset al cambio fase; adattamento basato sulle unità effettive.
  - [ ] Stop attende il batch corrente, poi cancel senza abort/rollback. Se tutto era già concluso può risultare successo.
  - [ ] Close disponibile al termine e form ripristinato.
- [ ] **N — Reset al nuovo avvio:** in ciascun caso sotto, entrambe le etichette iniziano da `Preparing images...`, senza fase/dominio/separatore, contatore, messaggio, animazione o valore ARIA ereditati. Pulsanti e form correttamente ripristinati; nessun backdrop residuo.
  - [ ] Nuovo avvio dopo successo.
  - [ ] Nuovo avvio dopo Stop.
  - [ ] Nuovo avvio dopo un errore.
- [ ] **N — Run precedente dopo refresh.**
  - [ ] Nuovo tentativo con conflitto annullabile per il proprietario e una sola conferma.
  - [ ] Rifiuto della conferma senza invio di cancel.
  - [ ] Chiusura della conferma senza invio di cancel.
  - [ ] Conferma Stop: un solo POST con run esatto; risposta positiva solo con stesso run e `status=cancelled`, con notifica nativa.
  - [ ] Form disabilitato durante la richiesta e poi riabilitato.
  - [ ] Nessuna apertura o aggiornamento del progresso, retry o nuovo start/batch automatico.
  - [ ] Successivo avvio manuale possibile dopo cancel riuscito.
  - [ ] Doppio invio impedito e transizioni delle modali corrette anche con risposta rapida.
- [ ] **N — Un errore reale del flusso UI**, per esempio rete offline durante una richiesta. Integrare questa prova con reset e rimozione dell'avviso; non serve riprodurre tutti i codici già coperti dai test.
  - [ ] Notifica/messaggio appropriato, nessun falso successo o annullamento dichiarato riuscito.
  - [ ] Form riabilitato e nessun retry.
- [ ] **N — Avviso `beforeunload`:** provare refresh/navigazione/chiusura in un browser desktop supportato nei casi sotto, senza una matrice di tutti i browser/mobile.
  - [ ] Avviso durante l'elaborazione.
  - [ ] Avviso durante l'attesa dopo Stop.
  - [ ] Avviso durante il cancel del run precedente.
  - [ ] Scegliendo di restare, l'operazione continua.
  - [ ] Il nostro avviso non resta attivo dopo successo.
  - [ ] Il nostro avviso non resta attivo dopo annullamento.
  - [ ] Il nostro avviso non resta attivo dopo errore.
  - [ ] Il nostro avviso non resta attivo dopo conflitto concluso.

### Riscontri BO storici, senza attribuirli alle correzioni successive

- [x] **Problema osservato dall'utente:** dopo refresh il nuovo avvio incontrava `Another thumbnail regeneration is already running.` e non permetteva di annullare la prenotazione precedente. Ha motivato l'aggiunta di `cancellableRunId`.
- [x] **Problema successivo osservato dall'utente:** compariva la conferma del run precedente, ma Stop riapriva indebitamente il progresso, segnalato con il solo pulsante Stop. Ha motivato la distinzione UI dell'annullamento precedente. Questo riscontro non conferma l'esito della POST cancel.
- [x] **Problema osservato dall'utente:** un nuovo avvio mostrava temporaneamente la fase precedente. Ha motivato il reset completo prima dell'apertura; non è una validazione del reset corretto.

Non sono disponibili conferme funzionali conclusive dopo le rispettive correzioni: le voci N restano aperte.

## Verifiche di integrazione e retrocompatibilità

### Confermate e da non ripetere senza motivo

- [x] **Rotte dopo `eb7c31cdd69`:** registrate `admin_image_settings_thumbnail_regeneration_start`, `_batch`, `_cancel` e `admin_image_settings_regenerate_thumbnails`; tutte POST, le tre AJAX in JSON e associate ad `AdminImages`.
- [x] **Servizi dopo `eb7c31cdd69`:** registrati `StartThumbnailRegenerationHandler`, `RegenerateThumbnailsBatchHandler`, `CancelThumbnailRegenerationHandler` e `ThumbnailRegenerationProcessor`; i tre handler hanno tag `messenger.message_handler`, comando corretto e dipendenza dal processore. Eventuale inlining di servizi privati non è errore. Non equivale alla prova di una richiesta HTTP reale.
- [x] **DI storica del processore dopo `3bf89c19efd`:** `Public: yes`, `Autowired: yes`, `Shared: yes`, `Abstract: no`, allora `Usages: none`. Il comando non includeva `--show-arguments`: non dimostrava l'istanziazione o la risoluzione di tutti gli argomenti.
- [x] **Dipendenze, 10 dicembre 2026:** confronto dei metadati di `composer.lock` e `vendor/composer/installed.json`: 286 versioni corrispondenti, nessun pacchetto mancante, aggiuntivo o discordante; Cache 6.4.52 e Lock 6.4.51. Precedente vendor 6.4.50 disallineato, poi aggiornato dall'utente. Non prova integrità dei file, requisiti della piattaforma o funzionamento runtime; nessuna nuova installazione richiesta.
- [x] **Revisioni statiche documentate:** revisione globale dei 32 file del diff sorgente da `61a8cbef88aaecd49b7317a0add100785577ebf5` a `27c6a435b2d`, esclusa `_contesto/`, positiva, seguita dalle revisioni circoscritte delle correzioni (placeholder/fase, annullamento precedente, reset/beforeunload). Nessun difetto bloccante individuato nella pipeline, nel lock o nei replay; architettura e complessità giudicate proporzionate. Non sono prove funzionali o approvazione al merge. Nelle consegne sono documentati controllo del diff, formato UTF-8/LF e newline finale dei file modificati.

Comandi già utilizzati o conservati per ispezione; non costituiscono nuovi obblighi di esecuzione. Dalla root:

```powershell
php bin/console debug:router admin_image_settings_thumbnail_regeneration_start
php bin/console debug:router admin_image_settings_thumbnail_regeneration_batch
php bin/console debug:router admin_image_settings_thumbnail_regeneration_cancel
php bin/console debug:router admin_image_settings_regenerate_thumbnails
php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\StartThumbnailRegenerationHandler' --show-arguments
php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\RegenerateThumbnailsBatchHandler' --show-arguments
php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\CancelThumbnailRegenerationHandler' --show-arguments
php bin/console debug:container 'PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor'
```

L'ispezione del processore con `--show-arguments` e quella dell'handler sincrono erano previste ma non risultano confermate come esecuzioni specifiche; non renderle obbligatorie se il relativo percorso reale è già provato. Per servizi privati eventualmente inlined usare `debug:container --show-hidden`.

### Necessarie ancora prive di esito confermato

- [ ] **N — Percorso CLI sincrono minimo:** completamento su piccolo campione, messaggi ed exit code coerenti, nessuna conversione in esecuzione parziale. Una prova è sufficiente; non serve tutte le combinazioni con/senza eliminazione.
- [ ] **N — Sicurezza HTTP reale:** controllare almeno il rifiuto di token CSRF alterato e di un profilo senza update, senza effetti. I test controller con mock non certificano l'applicazione reale degli attributi di sicurezza. Non ripetere manualmente ogni permutazione di run/progressivo già coperta automaticamente.

Comando CLI minimo dalla root, su installazione di sviluppo:

```powershell
php bin/console prestashop:thumbnails:regenerate categories 0
```

## Verifiche condizionali o facoltative

Le voci sotto conservano i rischi e i casi storici senza trasformarli in una matrice obbligatoria. Possono essere chiuse dalla stessa prova N o considerate non applicabili con motivazione. I limiti tecnici accettati restano nell'analisi e nel documento funzionale.

- [ ] **C — Watermark reale**, se è disponibile un modulo compatibile: invocazioni su `actionWatermark`, immagini utilizzabili e hook `actionOnImageResizeAfter` con nomi definitivi/parametri corretti. Anche senza nuovi resize il passaggio watermark deve conservarsi. Se assente, dichiarare che l'integrazione con moduli reali non è stata provata.
- [ ] **C — BO/CLI con utenti di sistema differenti:** accesso comune a cache/lock e rifiuto di una seconda rigenerazione durante la prima; niente interventi manuali sui lock. Necessario se questa configurazione è usata. Le costruzioni dirette dell'handler senza guardia sono un limite dichiarato, non una garanzia da dimostrare.
- [ ] **C — Multistore**, se utilizzato: cambio contesto in altra scheda arresta i batch; cancel del proprietario resta consentito; file condivisi senza filtro shop. Configurazioni e moduli diversi non devono essere presentati come congelati universalmente.
- [ ] **C — Lingua BO diversa dall'inglese:** controllare conferme, fasi, etichette, stati, errori e notifiche tramite traduzioni native, se una lingua alternativa è disponibile. Nuove stringhe possono richiedere cataloghi aggiornati; non è richiesta una traduzione completa. Il dialogo `beforeunload` usa testo/lingua del browser.
- [ ] **C — Altri listener `beforeunload` effettivamente presenti nella pagina:** verificare che la rimozione del nostro non rimuova gli altri; un loro avviso ancora attivo è legittimo. In assenza di altri listener, il controllo statico dell'uso di add/remove con lo stesso riferimento è sufficiente; non serve creare infrastruttura dedicata.
- [ ] **C — Demo**, se l'ambiente è disponibile: rifiuto JSON delle azioni AJAX senza effetti. La possibile asimmetria demo del percorso sincrono è preesistente e fuori scope, non una correzione necessaria di questa PR.
- [ ] **F — Ulteriori entità/tipi/formati:** «Tutte», tipo singolo/tutti, categorie `_thumb`, JPG con qualità differenti, PNG/WebP/AVIF e placeholder con/senza originale della lingua. Ampliare solo dove emergono problemi distinti, oltre ai due casi N rappresentativi.
- [ ] **F — Ulteriori errori operativi:** originale mancante/vuoto, permessi di scrittura o cancellazione negati, errore di salvataggio, nessun falso successo e dettagli nei log. I nuovi scenari essenziali sono implementati ma ancora da eseguire nella sezione del 12 dicembre; non simulare ogni guasto nell'installazione.
- [ ] **F — Concorrenza manuale estesa:** due schede/due impiegati, cancel mentre il lock è occupato, A sostituito da B durante conferma, cancel ripetuto e continuazioni dopo cancel. Coperti nei contratti automatici; una verifica browser aggiuntiva è utile se si sospetta un problema d'integrazione, non obbligatoria in ogni combinazione.
- [ ] **F — Protocollo HTTP esteso:** limite fuori intervallo/form invalido (422), run perso/scaduto (410), proprietà/CSRF/demo (403), contesto/sequenza/lock (409), errori operativi (500). Non ripetere l'intera matrice dei test controller/storage; resta necessaria la prova HTTP reale minima sopra.
- [ ] **F — Arresto in ogni fase, chiusura del browser e scadenza:** non occorre attendere 15 minuti per confermare una costante già verificata nel codice. Se provati, nessuna ripresa automatica o annullamento dichiarato riuscito senza risposta; la perdita della risposta può lasciare la prenotazione. Nessuna garanzia di avviso mobile o dopo chiusura forzata.
- [ ] **F — Prestazioni/stress:** cataloghi molto grandi, costo delle liste/preparazione/regex, memoria, resize o moduli lenti e batch filigrana multipli. Osservare più batch nel campione N è sufficiente per questa chiusura; benchmark dettagliati solo se emergono anomalie. Non dichiarare timeout impossibili o obiettivi prestazionali misurati senza evidenza.
- [ ] **F — Pulizia cache durante il run:** verificare che la normale pulizia dell'ambiente non rimuova stato/lock dedicati. Collocazione già verificata staticamente; nessuna cancellazione manuale di `var/cache/thumbnail_regeneration/` come prova o rimedio.
- [ ] **F — CLI con eliminazione e fallback senza JavaScript:** regressione aggiuntiva su campione sacrificabile; il percorso sincrono con la firma precedente è già coperto nei punti modificati. Solo se utile, dalla root: `php bin/console prestashop:thumbnails:regenerate categories 0 --delete`.
- [ ] **F — UI non direttamente modificata:** filtro tipi immagine, impostazioni e grid, se non già osservati nella sessione N; nessuna nuova campagna di regressione completa.
- [ ] **F — E2E e matrice browser/mobile:** valutare eventuale adeguamento dei page object della campagna immagini se viene utilizzata la suite esterna `@prestashop-core/ui-testing`. Nel workspace UI precedentemente esaminato la libreria non era installata e nessun caso E2E era stato modificato. La prova manuale mirata non richiede installarla né eseguire l'intera suite PrestaShop.

Per ispezioni DI aggiuntive, solo se servono a diagnosticare un problema reale:

```powershell
php bin/console debug:container 'PrestaShop\PrestaShop\Adapter\Image\ThumbnailRegenerationProcessor' --show-arguments
php bin/console debug:container 'PrestaShop\PrestaShop\Core\Domain\ImageSettings\CommandHandler\RegenerateThumbnailsHandler' --show-arguments
php bin/console debug:container 'PrestaShopBundle\Controller\Admin\Improve\Design\ThumbnailRegenerationController' --show-arguments
```

L'indicazione storica «Eseguite dall'utente, non da Codex» davanti al vecchio elenco di scenari descriveva chi avrebbe eseguito le prove, non un esito positivo: nessuna di quelle prove è stata marcata completata senza un riscontro specifico.
