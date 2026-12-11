# Analisi tecnica

## Reset della modale e avviso prima dell'abbandono

Causa del testo residuo verificata: `started` aggiornava soltanto `.js-thumbnail-phase`, mentre `.progress-details-text` manteneva l'ultima fase. Ora la pagina richiama `showPhase('', 'prepare')`, con gestione del dominio assente, prima dell'apertura; azzera contatore/barra, rimuove animazione e `aria-valuenow`, ripristina limiti ARIA 0–100, messaggi e pulsanti. Il ramo `cancellingPrevious` continua a uscire prima del reset e non aggiorna né apre la modale.

Ricerca nel core: nessun `beforeunload` individuato nei percorsi CSV legacy/Symfony esaminati. `ImportProgressModal::reset()` ripristina anche la relativa etichetta, ma dipende dai selettori CSV e non viene riutilizzato direttamente. I gestori `beforeunload` trovati nella gestione moduli (`initPageChangeProtection`), uploader legacy, traduzioni e iframe sono specifici dei rispettivi flussi; nessuna utility generica adatta individuata.

Implementazione minima approvata: handler locale nella pagina immagini, con `preventDefault()` e `returnValue` non vuoto per compatibilità; nessun messaggio applicativo personalizzato. Registrazione con `addEventListener` su `started`, prima del ramo cancel precedente, rimozione con lo stesso riferimento all'inizio di `settled`. Non usa `window.onbeforeunload`, rimozioni generiche o stop della propagazione, preservando gli altri listener. Copre l'intera sequenza, l'attesa dopo Stop e il cancel esplicito; non resta durante le sole conferme dopo un conflitto concluso.

`ThumbnailRegenerator::start()` emette ora `started` dentro il `try`, come `cancel()`: un errore sincrono del rendering iniziale passa da catch/finally, ripristina `running` ed emette `settled`, consentendo la rimozione dell'handler. Nessun nuovo evento o modifica al protocollo. Il test esistente include un caso di eccezione sul listener iniziale di start; non aggiunta infrastruttura DOM. Reset, dialogo e coesistenza dei listener restano da verificare nel BO.

Limiti: testo e lingua del dialogo sono del browser; necessaria un'interazione precedente; evento non affidabile in tutte le chiusure, specialmente mobile. L'utente può comunque uscire: nessun reset del lock, HTTP abort, retry, persistenza o cancel durante unload. Sola revisione statica, nessun test/build/verifica funzionale eseguiti; modifiche senza staging/commit.

## Correzione UI successiva a `a8325c2cc108`

Nella prova BO l'utente ha segnalato che Stop nella conferma del run precedente riapre `Regenerate thumbnails`, mostrando soltanto Stop. Causa della riapertura verificata nel sorgente: `cancel()` emette `started(true)`, ma il listener apre incondizionatamente il progresso; anche gli eventi successivi ne aggiornano il contenuto. Il dettaglio del solo pulsante Stop non è interamente spiegato dal sorgente (che dovrebbe nasconderlo) e non è stato riprodotto da Codex. La riapertura non prova che una POST cancel sia stata inviata o abbia avuto successo; nessun difetto backend dimostrato.

Correzione approvata e applicata esclusivamente ai due TypeScript e al test frontend esistente: la pagina conserva la modalità ricevuta tramite `cancelling`; durante cancel del run precedente disabilita il form, salta apertura/indicatori/eventi di progresso e usa `window.showSuccessMessage` o `window.showErrorMessage`. Il testo di annullamento già tradotto in Twig è riutilizzato; errori server già localizzati e fallback tecnico invariati. `settled` ripristina i controlli originariamente abilitati e azzera la modalità senza agire sulla modale. La conferma resta chiusa prima della richiesta. Nessun nuovo evento, helper, classe o template; arresto ordinario nella modale invariato.

Gli eventi iniziali di `cancel()` sono ora dentro il `try`: un errore sincrono del listener attraversa catch/finally, riporta `running=false` ed emette `settled`. Resta invariato il successo solo per risposta con stesso run e stato `cancelled`; nessun retry o start automatico. Il backend conserva lock, proprietà, scadenza, controllo del run sostituito e salvataggio terminale. La prenotazione della prova dell'utente non può essere dichiarata terminata senza evidenza HTTP/runtime.

Test adeguati: parametro/eventi dell'annullamento esplicito, ripristino dopo eccezione nei listener `started`/`stopping`, nessun successo per risposta riferita a un altro run o ancora `running`. Test, build e verifiche funzionali non eseguiti; rendering modali e notifiche da controllare nel BO senza nuova infrastruttura DOM. Modalità permanente: staging/commit esclusivamente dell'utente, nessun push/squash/rebase/amend; le istruzioni precedenti di commit automatici sono superate. Nessuna ulteriore attività della roadmap avviata.

## Annullamento del run precedente dopo refresh — implementazione approvata

Problema riscontrato dall'utente nel BO: il refresh perde lo stato del client, ma non la prenotazione server; un nuovo avvio restituisce `Another thumbnail regeneration is already running.` senza possibilità di annullare il run precedente. Verificata sul codice la causa: `acquire()` e `assertAvailable()` condividono il codice di conflitto, mentre soltanto il secondo può leggere sotto lock la prenotazione e il suo proprietario.

- `ThumbnailRegenerationStorage::assertAvailable(?int $employeeId = null)` mantiene il controllo esistente e associa il run all'eccezione soltanto per una prenotazione `running`, non scaduta, dello stesso impiegato. `start()` passa il proprietario già validato; la guardia sincrona continua senza argomenti e senza metadato. Stato persistito e scadenza invariati; nessuna lettura in assenza del lock.
- `RegenerateThumbnailsException` conserva gli argomenti `message`, `code`, `previous`, tutti con i default preesistenti; aggiunge un quarto argomento opzionale e `getCancellableRunId()`. Il controller espone il campo solo per un conflitto del comando start; payload precedente e HTTP 409 conservati. Nessun nuovo tipo di eccezione, DTO, endpoint o servizio.
- `ThumbnailRegenerator::request()` conserva il metadato solo da un 409 JSON fallito dell'URL start con codice di conflitto e identificativo valido; `start()` emette un evento dedicato senza proseguire. La pagina aspetta `hidden.bs.modal` prima di aprire `ConfirmModal`; se l'apertura del progresso è ancora in transizione, rinvia la chiusura a `shown.bs.modal` e rimuove il listener dopo la chiusura. Invii bloccati durante conferma e richiesta cancel.
- Alla conferma, dopo la chiusura della conferma stessa, `cancel(runId)` riusa POST, URL e token esistenti. Esito positivo soltanto per lo stesso run in stato `cancelled`; nessuna chiamata start/batch o retry. Rifiuto/chiusura della conferma non inviano cancel. Testi tramite `trans` Twig e domini nativi, senza stringhe di risposta inserite nell'HTML della conferma.
- Cancel server invariato: lock comune, identità esatta del run e proprietà nuovamente verificate. Sostituzione A→B: 410 sul cancel di A, B preservato; altro proprietario: 403; stesso cancel ripetuto: idempotente finché resta il record; run terminato: 409; scaduto/perso: 410. Batch iniziato nel frattempo: 409, nessuna interruzione forzata né annullamento dichiarato riuscito. Dopo cancel riuscito le continuazioni ammesse restituiscono il terminale senza immagini; le richieste fuori sequenza restano rifiutate.

Limite accettato: se il lock è occupato, sia BO batch sia sincrono/CLI causano conflitto senza `cancellableRunId`. Nessun tentativo di aggirare il lock o garanzia di annullamento al primo invio. Immagini già modificate conservate, nessun rollback. Test aggiornati nei tre file esistenti storage/controller/frontend e revisione statica completata; nessuna esecuzione o nuova validazione funzionale. Comandi e controlli manuali nel piano, senza avanzare ulteriormente nella roadmap.

## Esito della revisione globale e correzioni approvate

Revisione statica del diff `61a8cbef88aaecd49b7317a0add100785577ebf5` → `27c6a435b2d`, esclusa `_contesto/`: esaminati tutti i 32 file e le interazioni; nessun difetto bloccante individuato nella pipeline, nel lock o nei replay. Architettura e complessità proporzionate ai requisiti. Conservate le osservazioni e i limiti, senza considerare la revisione una validazione funzionale o un'approvazione al merge.

- **Fase mostrata, difetto confermato e corretto:** `domain/phase` descrivono il checkpoint appena elaborato, mentre `nextDomain/nextPhase` identificano la richiesta successiva. Il client ora emette `phaseStarted` dopo l'avvio AJAX soltanto al cambio della coppia dominio/fase; la pagina mostra etichetta nuova e barra Bootstrap indeterminata, senza contatori precedenti. Alla risposta riprende il rendering del progresso confermato. Nessuna modifica HTTP/backend per questo punto; annullamento controllato prima di avviare il batch, terminali invariati.
- **Lingua placeholder, query ripetuta confermata e ridotta:** il batch prima ometteva `$defaultLanguage`, provocando `findOneBy()` a ogni unità. Ora risolve una volta nel batch interessato e passa l'oggetto al parametro già esistente. ID dal valore `PS_LANG_DEFAULT` letto nel fingerprint con `ShopConstraint`; nessuna lettura di configurazione senza scope aggiunta. Nessun cambiamento alle primitive, ai fallback o al percorso sincrono.
- **Regex, ottimizzazione valutata e rinviata:** il sincrono originale costruiva i pattern prima del ciclo prodotti; la primitiva condivisa li ricostruisce per directory. Per riusarli fra directory servirebbero parametri aggiuntivi attraverso enumerazione/cancellazione e preparazione condivisa, oppure memoizzazione nel servizio. Evitate firme più complesse, nuove astrazioni/cache e duplicazioni per un costo non misurato. Codice invariato; misurare insieme a scansioni, liste e resize prima di un eventuale intervento.
- **Demo, possibile criticità preesistente:** nuova guardia AJAX presente; `regenerateThumbnailsAction()` non ha controllo demo né `DemoRestricted`, come nella base. Raggiungibilità/permessi su una demo da verificare separatamente; nessun intervento autorizzato in questa PR.
- **Altre osservazioni senza intervento:** firme complete e CLI conservate, query keyset e contratti terminali coerenti, traduzioni native e messaggi tecnici nei log. Eventuali decoratori esterni dei soli metodi completi non intercettano automaticamente le primitive batch; nessun caso concreto trovato nel repository. Nessuna nuova astrazione richiesta.

Test adeguati senza nuovi file: processore con due placeholder nello stesso batch e una sola risoluzione della lingua; test frontend positivo con evento `finished`, avvio fase dopo richiesta e reset anche al cambio dominio; annullamento senza avvio della fase successiva. Soltanto revisione statica, nessuna esecuzione. Restano da verificare runtime liste/preparazione, singole immagini e hook costosi, permessi web/CLI, moduli e UI compilata. Comandi nel piano; nessuna ulteriore attività degli step 7–8.

## Stato delle verifiche dopo `eb7c31cdd69`

L'utente ha comunicato esito positivo di tutti i test automatici mirati degli step 2–6: considerando l'ultima esecuzione per file, 37 test PHP e 164 asserzioni, più 4 test Mocha (41 test complessivi). Rieseguito solo il controller PHP aggiornato; gli altri cinque file conservano l'esito precedente. Verificate registrazione delle quattro rotte POST e dei quattro servizi, tag e dipendenze dei tre handler. Revisione statica degli step 5–6 e rifinitura positiva. Ambiente, risultati specifici e warning sono raccolti una sola volta nel piano, sezione «Esiti delle verifiche dopo `eb7c31cdd69`».

Questi risultati aggiornano le note storiche di test da eseguire riportate nelle consegne sotto. Nessuna esecuzione aggiuntiva di Codex. Build, pulizia cache, prove funzionali BO, manuali sincrone/CLI e prestazionali ancora pendenti: non considerare conclusa la validazione funzionale. Step 7 non avviato; nessun cambiamento alle decisioni progettuali.

## Revisione circoscritta e rifinitura degli step 5–6

Verificati sul commit `db0272126c7` i sei punti richiesti; esito approvato dall'utente. `ConfirmModal` invoca la conferma sul click e `Modal` invoca `closeCallback` su `hidden.bs.modal` anche dopo la conferma: il flag `confirmed` della pagina garantisce l'avvio successivo alla chiusura. Nessun listener core trovato per `btn-confirm-form`, presente solo sul pulsante: rimossa la classe residua, mantenendo tutti gli altri attributi. Nessun cambiamento al client o ai componenti modal.

`ShopContext::getId(): int` è coerente con i comandi: `ShopContextSubscriber` usa `ShopListResolver::resolveRepresentativeShopId()` per shop/gruppo/tutti e fallback allo shop predefinito; il builder carica uno shop concreto. Scope e ID rappresentativo restano distinti nel fingerprint. `ThumbnailRegenerationStorage::requireState()/beginBatch()` e `ThumbnailRegenerationProcessor::response()` garantiscono identità, proprietario e progressivo; non aggiunti confronti client. Un confronto rigido con il progressivo richiesto sarebbe incompatibile con il replay terminale ammesso dal server.

Correzione approvata: `ImageSettingsController::thumbnailErrorMessage()` riceve facoltativamente la fase del risultato fallito. Il mapping esplicito dei codici resta prioritario; solo il fallback distingue `prepare`, `delete_root/delete_products`, `generate`, `watermark`, `placeholders`, con cinque stringhe native `Admin.Design.Notification`. Nei cataloghi esaminati non risultano stringhe equivalenti riutilizzabili senza percorsi o riferimenti impropri a timeout. Fase assente/sconosciuta o eccezione senza risultato: messaggio generico preesistente. Logging tecnico invariato. Le primitive aggregano stringhe tradotte con percorsi: non tentare di ricavarne cause più fini tramite parsing. Nessun nuovo codice, classe o modifica sincrona.

Corretto `testBatchRejectsInvalidCsrfBeforeDispatch()` (prima chiamava cancel). Parametrizzato il test controller sugli stati falliti: sei fasi operative, fallback assente/sconosciuto e priorità di un codice esistente, sempre senza esporre percorsi. Revisione statica completata; successiva esecuzione positiva dell'utente registrata nel piano. Nessun test/build/verifica funzionale eseguito da Codex, step 7 non avviato.

## Aggiornamento implementativo: step 6

Step 5 committato in `b20ed3556d1`, working tree pulito verificato prima del 6. Nuovo `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts`: trasporto AJAX sequenziale, stato terminale, arresto cooperativo, adattamento sulle unità effettive. Non contiene DOM: emette eventi tramite `EventEmitter` già fra le dipendenze; la pagina esistente gestisce form, conferma e rendering. Nessuna nuova dipendenza o astrazione di job.

Riutilizzati `ConfirmModal`, `Admin/Helpers/bootstrap_popup.html.twig` (stesso schema CSV), entry webpack `image_settings`, form Symfony, traduzioni PHP/Twig e `ImportBatchSizeCalculator` senza modificarlo. Valutato il generico `ProgressModal`: contiene viste/log/bulk e totale iniziale, non necessari alla modale per fase approvata; nessun refactoring per adattarlo. Non riutilizzati selettori e template specifici CSV.

Misura della richiesta nel browser con `markImportStart/End`, minimo/iniziale 1, massimo 100, obiettivo predefinito 5.000 ms e crescita massima predefinita ×4. Nuova istanza a ogni coppia dominio/fase; calcolo da `batchCount`, saltato per durata zero o batch vuoto. Progressivo successivo da `sequence` del server, senza offset client o cursor sulle immagini. Nessuna modifica al budget server consolidato.

Modale: fase e dominio localizzati, contatore della fase corrente, gestione totale zero senza divisioni, percentuale limitata a 100 per i totali SQL indicativi. Successo solo con stato `finished`; `failed` non dipende da `errorCode`. Controlli del form temporaneamente disabilitati e poi ripristinati; reset dei valori soltanto dopo successo. La modale attiva non si chiude con sfondo/Esc; l'arresto aspetta la risposta corrente e invia cancel, senza interrompere HTTP. Su errore di rete/JSON nessun retry o falso annullamento: il record può restare prenotato fino alla scadenza. Messaggi via `.text()`, nessun HTML da risposte.

Asset: import nel bundle esistente, nessuna entry/config webpack o bundle generato modificato. Necessaria build del tema da parte dell'utente prima della prova BO. Test frontend: quattro casi Mocha con infrastruttura esistente, jQuery trasporto simulato e nessun DOM artificiale; sequenzialità/doppio avvio/arresto, fallimento codice zero, adattamento con unità effettive/durata zero/reset fase, rete senza retry. Test, build e prove non eseguiti da Codex. Nuovi cataloghi di traduzione possono essere necessari per vedere tutte le nuove stringhe localizzate, pur essendo già estraibili.

## Aggiornamento implementativo: step 5

Base iniziale `15ba2c5cbe6`, branch previsto e working tree pulito. Tre comandi sotto `Core/Domain/ImageSettings/Command`, handler con interfacce nel dominio esistente, risultato `ThumbnailRegenerationState` (array scalare, senza entità). Delegazione diretta a `start/runBatch/cancel` del processore; nessuna duplicazione della pipeline o modifica allo storage.

Tre POST `admin_image_settings_thumbnail_regeneration_start`, `_batch`, `_cancel`, con `_legacy_controller: AdminImages`, `_format: json`; rotta sincrona preservata. All'avvio validazione del form esistente, request ID esadecimale a 32 caratteri; negli altri POST run ID della stessa forma, progressivo intero positivo e limite 1–100. Dipendente, `ShopConstraint` e shop rappresentativo derivano esclusivamente dai servizi di contesto server; annullamento senza vincolo sul contesto iniziale.

CSRF `thumbnail_regeneration` su ogni azione, oltre al CSRF del form iniziale. `AdminSecurity(jsonResponse: true)` preserva update; il listener nativo può restituire `{status:false,message}` per accesso negato. Demo: controllo JSON esplicito tramite `isDemoModeEnabled()`, come altre azioni core; l'attributo `DemoRestricted` è stato valutato ma produrrebbe redirect HTML. Nessuna modifica ai listener.

Risultati normali/terminali del processore conservati; `failed` genera errore anche con codice zero. HTTP: 409 conflitto/contesto/progressivo/interruzione, 410 run perso, 403 proprietà/CSRF/demo, 422 parametri/form invalidi, 500 errore operativo o tecnico. Il codice non basta a stabilire il successo. Errori del form già localizzati; errori di protocollo mappati a stringhe estraibili nei domini PrestaShop; dettagli delle primitive/eccezioni registrati nel logger core e non esposti indiscriminatamente al browser. Nessun retry o riavvio implicito.

Test controller esistente ampliato con sei casi essenziali: CSRF, form di avvio, limite, stato fallito con codice zero senza esposizione di dettagli, run perso e annullamento senza shop. Revisionati staticamente e poi superati dall'utente dopo la rifinitura. Verifiche HTTP/permessi reali ancora pendenti. Nessun test precedente dichiarato nuovamente superato.

## Riscontro runtime disponibile

L'11 dicembre 2026 l'utente ha eseguito tutti i sei file di test mirati degli step 2–4 sul codice consolidato (`3bf89c19efd`): 23 test, 109 asserzioni, nessun errore o fallimento. Registrazione del processore nel container Symfony confermata. Deprecazioni presenti, origine non ancora accertata. Esiti e comandi in `03_IMPLEMENTATION_PLAN.md`, sezione «Validazione automatica degli step 2–4». Verifiche manuali e prestazionali ancora pendenti.

## Consolidamento degli step 2–4

Revisione statica richiesta dall'utente, base `2cb42e4b1b5`, working tree inizialmente pulito sul branch di sviluppo. Le correzioni sotto superano le indicazioni contrastanti delle consegne storiche. Nessun test o verifica funzionale eseguiti da Codex durante il consolidamento.

| Punto | Esito verificato e intervento |
|---|---|
| 1. Formati | Confermate chiamate ripetute, anche per tipo prodotto. Il componente mantiene già i formati in memoria: non erano query ripetute. Ripristinata una sola acquisizione per operazione sincrona completa, passata alle primitive mediante ultimo parametro opzionale; nel batch una lettura in memoria per immagine/unità, fuori dai cicli tipi/formati. Nessuna cache aggiuntiva. |
| 2. Errori accumulati | Confermati `array_merge()` per immagine nel sincrono; sostituiti con append dei singoli errori, preservando ordine e controlli timeout. Nessun test della sola scelta dell'algoritmo. |
| 3. Directory mancante | Confermato possibile ritorno senza errori del `continue` non prodotto. Nel batch controllo della directory principale all'ingresso della fase e della primitiva non prodotto, invalidando la stat cache. Lo skip storico del percorso sincrono rimane; non si promette isolamento da rimozioni esterne durante la singola unità. |
| 4. Terminali/duplicati | `fail()` perdeva il codice della causa; il primo errore e il replay potevano differire. Ora codice e stato terminale sono persistiti; annullamento azzera gli errori. `response()` impone run/progressivo/stato autorevoli del record. Terminali restituibili per progressivo corrente o successivo, senza immagini né riapertura del run; altri progressivi rifiutati. I contatori da annullamento/arresto anomalo derivano dal checkpoint, con zero unità per tale risposta; il risultato di un batch regolarmente concluso rimane rigiocato integralmente. |
| 5. Cache illeggibile | Garanzia precedente troppo forte: Symfony può restituire un miss. Nessun nuovo meccanismo: `requireState()` rifiuta continuazione su record perso; la lista assente ferma il processo senza ricostruzione. Precisati limiti di prenotazione e deduplicazione dopo perdita dello stato. |
| 6. Budget | Decisione approvata recepita: cinque secondi monotoni cooperativi, almeno una unità, controllo prima delle successive, normale salvataggio del cursore. Rimossi `batchBudget()`, `hasTime()`, residuo PHP/margine e timeout specifico batch. Sincrono invariato. |
| 7. Errori specifici | Confermata perdita dei dettagli sia nel processore sia nel gestore sincrono. Entrambi ora propagano i messaggi delle primitive tramite `RegenerateThumbnailsWriteException`. Restano messaggi generici quando il contratto restituisce solo un booleano (placeholder/directory), senza inventare cause. Timeout sincroni mantengono trattamento storico. |
| 8. Liste | Confermata deserializzazione di entrambe a ogni batch. Nessuna ottimizzazione introdotta: `hasItem()` può a sua volta deserializzare; caricare solo la lista usata rinvierebbe/ometterebbe la rilevazione della perdita dell'altra. Nessun costo misurato giustifica ulteriori metadati o strutture. |

**Evidenza vendor locale:** `vendor/symfony/cache/Traits/FilesystemTrait.php::doFetch()` salta file assenti/non apribili; `DefaultMarshaller::unmarshall()` può fallire; `AbstractAdapterTrait::getItem()` intercetta le eccezioni e restituisce un item non hit. Un hit di tipo inatteso viene invece rifiutato dallo storage come stato invalido. Non è possibile distinguere sempre assenza e illeggibilità attraverso il contratto PSR-6. `FilesystemTrait::doHave()` può delegare a `doFetch()`: il semplice uso di `hasItem()` non garantisce di evitare la deserializzazione. Non modificato il vendor.

**Limite reale:** perso il record, la prenotazione logica e la memoria degli avvii non sono ricostruibili; una nuova continuazione del vecchio run fallisce. Un nuovo avvio esplicito può essere autorizzato sotto lock e rieseguire la selezione richiesta, inclusa la cancellazione se scelta; non è una ripresa automatica. Il client futuro non deve ritentare automaticamente un avvio fallito. Lock fisico e marker disponibili restano le protezioni previste, senza storico o persistenza aggiuntivi.

**Confronto CSV verificato:** `js/admin/import.js::importNow()` adatta il numero di righe dopo la risposta verso 5.000 ms, ×4 massimo e 5–100; `AdminImportController.php` tenta `max_execution_time=0`, senza deadline server di cinque secondi. `ImportBatchSizeCalculator` riprende la stessa logica nel percorso Symfony non ordinario, con errore per durata zero. `ImportJobSequencer::drive()` usa invece un budget numerico (default 100, comando 1–1000), porzioni fino a 20 e nessuna deadline temporale; zero progresso restituito dall'importer è un errore distinto. Si riutilizzerà il calcolatore, non il sequencer specifico dei job. Il budget server delle miniature rimane una salvaguardia aggiuntiva, senza equivalerlo a un limite PHP/HTTP.

**Test:** aggiornati quattro file già presenti; aggiunti casi mirati negli stessi file per formati acquisiti una volta, directory persa, annullamento/duplicati, budget esaurito prima della prima unità e cache non deserializzabile. Il caso temporale attende intenzionalmente 5,1 secondi, senza clock o API di produzione dedicati ai test. Successivamente eseguiti dall'utente con esito positivo; comandi e risultati nella validazione automatica del piano. Nessun file/classe nuova né step 5 anticipato.

**Osservazione preesistente, non riprodotta:** se il tentativo del costruttore di impostare 7.200 secondi non ha effetto e il valore effettivo resta `max_execution_time=0`, i confronti sincroni con `maxExecutionTime - 4` possono segnalare timeout anche se PHP è illimitato. Evidenza condizionale nei metodi completi/primitive con controllo sincrono, già presente nella base; nessuna correzione in questa attività, che richiede esplicitamente di conservarli. Il batch non usa più tali confronti.

## Aggiornamento implementativo: step 4

Implementato e revisionato staticamente l'11 dicembre 2026, partendo da `4a979b9baed` sul branch di sviluppo con working tree pulito. Nessun test, lint, caricamento del container o verifica funzionale eseguiti. Le sezioni storiche restano riferite al `develop` `61a8cbef88aaecd49b7317a0add100785577ebf5`.

- Nuovo `src/Adapter/Image/ThumbnailRegenerationProcessor.php`: `start()`, `runBatch()`, `cancel()` mantengono il lock durante stato ed effetti. Il duplicato completato restituisce il risultato salvato prima di interrogare configurazione o immagini. Errori di dominio terminano il run; eccezioni inattese lasciano il marker incerto, senza replay automatico. Fallimenti del checkpoint finale propagati, senza dichiarare successo.
- Sequenza per dominio: `prepare` → `delete_root` opzionale → `delete_products` opzionale → `generate` → `watermark` prodotti → `placeholders`. Le fasi senza lavoro vengono saltate; quelle SQL terminano dall'esaurimento della query e possono richiedere un'ultima richiesta vuota. Massimo ID e conteggio sono acquisiti nella preparazione del dominio prodotti, senza snapshot transazionale.
- Preparazione senza effetti sulle immagini: riutilizza le due enumerazioni esistenti (nessuna duplicazione delle regex), salva le liste complete del solo dominio corrente e poi il checkpoint. Resta il costo di due scansioni quando è richiesta la cancellazione nei domini non prodotto; eventuale fusione va valutata solo su misure concrete. Liste mancanti durante una fase operativa: errore, mai ricostruzione.
- `ProductImageRepository::getThumbnailGenerationBounds()` e `getImagesForThumbnailGeneration()` usano QueryBuilder, massimo/conteggio e keyset `lastId < id_image <= maximumId`, limite 1–100. L'iteratore completo esistente è invariato. Totali SQL indicativi; upload sopra il massimo esclusi, modifiche sotto il massimo non isolate.
- Unità e primitive rispettano le decisioni approvate: immagine con tutti i tipi/formati; filigrana con tutte le righe modulo, anche ripetute e con tipi vuoti; placeholder tipo/lingua. Le liste modulo sono acquisite all'ingresso della fase e confrontate prima dei relativi batch. Nessun nuovo resize o hook parallelo.
- Contesto ricevuto esplicitamente dal chiamante server: `ShopConstraint` e shop rappresentativo. Firma delle otto impostazioni effettive tramite `ShopConfigurationInterface`, metadati dei tipi e lingue; nessuna entità in cache. Si verifica anche l'ordine acquisito dei tipi, evitando che un riordino fra richieste sposti il cursore placeholder o cambi i parametri watermark. Lingue ordinate per ID per stabilizzare il cursore; nessuna modifica dell'ordine dei moduli o dei tipi.
- Budget iniziale dello step 4: cinque secondi con residuo PHP e margine, errore prima della prima unità. **Superato dal consolidamento sopra:** resta solo il budget monotono cooperativo, con almeno una unità e nessun calcolo del residuo PHP. Preparazione e singola unità non preemptibili; controlli sincroni invariati.
- Risultati interni: run, progressivo, stato, dominio/fase elaborata, contatori, unità effettive, durata, fine fase, dominio/fase successivi ed errori. Il cursore resta esclusivamente nello stato server. DTO CQRS, traduzione/presentazione HTTP degli errori e adattamento JS restano agli step 5–6.
- Registrazione DI in `services/adapter/image.yml`. Test creati: quattro casi unit del processore e un caso integration del repository con tabella temporanea MySQL isolata; revisionati staticamente, allora da eseguire (superati nella validazione dell’11 dicembre). Comandi e prerequisiti in `03_IMPLEMENTATION_PLAN.md`.

Limiti confermati: indisponibilità FO durante cancellazione preventiva, nessun isolamento delle modifiche esterne o delle configurazioni arbitrarie dei moduli, lock per nodo, costo lineare delle liste, singola immagine/hook potenzialmente oltre budget. Nessuna validazione prestazionale o runtime disponibile. Nessun endpoint o client batch ancora collegato al BO.

## Aggiornamento implementativo: step 3

Implementato e revisionato staticamente dopo il commit `bbeb6cb56dd` dello step 2; nessun test eseguito. Nuovo `src/Adapter/Image/ThumbnailRegenerationStorage.php`, con pool PSR-6 e `LockFactory` Symfony, un solo record corrente, due liste e nessun nuovo framework di job. Codici degli errori aggiunti alla base `RegenerateThumbnailsException`, senza nuove classi di eccezione.

- `acquire()` restituisce il lock da mantenere per l'intera richiesta e rilasciare in `finally`; tutti gli accessi allo stato richiedono il lock. `assertAvailable()` controlla la prenotazione anche nel percorso completo.
- `start()` riserva il run senza elaborare immagini, riconosce l'avvio duplicato e pulisce solo il pool dati prima di un nuovo run. `beginBatch()` salva il marker prima degli effetti; un duplicato completato restituisce `inProgress=false` e il risultato memorizzato. Questo contratto è ora rispettato dal processore dello step 4, senza elaborare immagini duplicate.
- `completeBatch()` salva progresso/risultato e aggiorna l'attività; `cancel()` richiede il proprietario ma non il contesto iniziale. Marker orfani e contesto cambiato fermano il run senza replay. Cleanup delle liste prima del checkpoint terminale, così un errore non diventa un successo memorizzato.
- Scadenza logica di 900 secondi; entry cache senza scadenza fisica, namespace e directory condivisi tra ambienti e kernel. Il completamento sotto lock può superare la scadenza d'ingresso. Stato non valido, lista mancante e scritture fallite causano errori di dominio.
- Guardia iniettata nel gestore CQRS, con ultimo argomento opzionale per preservare i chiamanti a quattro argomenti; le istanze manuali senza guardia restano escluse dalla garanzia. CLI e BO via bus condividono la protezione, senza modifiche alla CLI.
- Registrazioni in `services/adapter/image.yml` e `services/core/domain/image_settings.yml`. Nessun caricamento del container, query, test o verifica funzionale eseguiti da Codex.
- Quattro test di integrazione mirati su cache/filesystem e lock reali, più un test unit del gestore prenotato. Creati/aggiornati e revisionati staticamente, allora da eseguire (superati nella validazione dell’11 dicembre). Fingerprint, enumerazione batch e fasi sono stati poi collegati nello step 4 sopra; API HTTP e modale sono successive.

## Aggiornamento implementativo: step 2

Implementato e revisionato staticamente il 10 dicembre 2026; test non ancora eseguiti al momento della consegna. Le sezioni storiche sotto descrivono la base sorgente analizzata, non lo stato corrente dei difetti corretti.

- `ImageThumbnailsRegenerator` ora espone primitive per enumerazione di originali/miniature, cancellazione del singolo file/directory prodotto, generazione per sorgente/prodotto, moduli watermark e applicazione per immagine, placeholder tipo/lingua. I metodi completi esistenti delegano alle primitive e restano nel percorso sincrono.
- Controlli temporali preservati: dopo il tipo per sorgenti non prodotto, dopo l'immagine prodotto, dopo il modulo per watermark. Le primitive non interrompono la singola immagine quando chiamate per il futuro batch; nessun cursore/batch implementato allo step 2.
- Selezioni regex, formati, fitment, parametri del resize, fallback lingua e query/modalità watermark conservati. Lettura directory fallita e cancellazione non riuscita generano eccezioni di dominio; file già scomparsi sono accettati. Il gestore controlla anche il `false` della cancellazione.
- Il controller verifica `isSubmitted()`/`isValid()` e mostra gli errori del form senza inviare il comando per un form invalido.
- Test aggiunti: selezione/cancellazione e mancanti, errore `unlink`, blocco del comando con form invalido; aggiornato il test del gestore per arresto su cancellazione fallita. Stato: creati/aggiornati e revisionati staticamente, allora da eseguire (superati nella validazione dell’11 dicembre). Comandi e verifiche in `03_IMPLEMENTATION_PLAN.md`.

## Base dell'analisi e legenda

Analisi statica del `develop` locale, commit `61a8cbef88aaecd49b7317a0add100785577ebf5`, svolta il 10 dicembre 2026. Non sono state eseguite rigenerazioni o prove runtime. Prima di implementare verificare eventuali differenze rispetto a questo commit.

Verifica successiva, stessa data: branch corrente `improvement/batch-thumbnail-regeneration`, HEAD `16f83b81985e2b54c48becfcc6ec82a2c7b125fc`; `develop` invariato. Il diff rispetto alla base sorgente contiene solo i quattro documenti `_contesto/`; working tree inizialmente pulito. Recepita la decisione sull'unità per immagine; dipendenze ora allineate come descritto sotto. Nessuna modifica ai sorgenti, test, commit o push in questa attività.

**Verificato** indica evidenze nel codice; **Approvato** indica soluzioni accettate dall'utente, ancora da implementare; **Da verificare** indica verifiche e limiti aperti. Tutte le proposte residue dell'ultima revisione sono state approvate il 10 dicembre 2026. Requisiti e decisioni sono in [01_CONTEXT.md](01_CONTEXT.md); sequenza e file previsti in [03_IMPLEMENTATION_PLAN.md](03_IMPLEMENTATION_PLAN.md).

## 1. Rigenerazione attuale: percorso verificato

| File/classe | Metodi o responsabilità |
|---|---|
| `src/PrestaShopBundle/Form/Admin/Improve/Design/ImageSettings/RegenerateThumbnailsType.php` | `buildForm()`: dominio `image`, tipo `image-type`, switch `erase-previous-images`, inizialmente `false`. |
| `src/PrestaShopBundle/Resources/views/Admin/Improve/Design/ImageSettings/form-regenerate-thumbnails.html.twig` | Form POST, avvisi e dati della conferma. |
| `admin-dev/themes/new-theme/js/pages/image-settings/index.ts` | Filtra i tipi in base al dominio; apre `ConfirmModal` e poi esegue il normale submit. Nessun batch o progresso. |
| `src/PrestaShopBundle/Resources/config/routing/admin/improve/design/image_settings.yml` | Rotta POST `admin_image_settings_regenerate_thumbnails`, collegata a `AdminImages`. |
| `src/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsController.php` | `regenerateThumbnailsAction()`: legge il form, invia il comando, aggiunge flash, redirect. Permesso `update`. |
| `src/Core/Domain/ImageSettings/Command/RegenerateThumbnailsCommand.php` | Costruttore con dominio, ID tipo e flag eliminazione; getters; nessun cursore. |
| `src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandler.php` | `handle(): void`, orchestrazione sincrona. Il concreto è in Core, non in Adapter. |
| `src/Core/Domain/ImageSettings/ImageDomain.php` | Enum `ALL`, `CATEGORIES`, `MANUFACTURERS`, `SUPPLIERS`, `PRODUCTS`, `STORES`; directory e ordine dei domini. |
| `src/Adapter/ImageThumbnailsRegenerator.php` | Operazioni filesystem, resize, filigrana e placeholder. |

Per ciascun dominio selezionato, il gestore legge i tipi applicabili tramite `ImageTypeRepository::findBy()` e svolge:

1. `deletePreviousImages()`, se richiesto.
2. `regenerateNewImages()`.
3. `regenerateWatermark()`, soltanto per i prodotti.
4. `regenerateNoPictureImages()`.

La cancellazione è quindi preventiva **per dominio**, non una cancellazione iniziale di tutti i domini prima di qualunque generazione. Errori di generazione vengono convertiti in eccezioni; il flusso si ferma prima dei passaggi successivi. Il controller cattura `Exception` e mostra un messaggio.

### Cancellazione

`deletePreviousImages()`:

- Scandisce la directory principale, comprese le miniature dei placeholder.
- Seleziona i nomi dei tipi richiesti, le estensioni di `ImageFormatConfiguration::SUPPORTED_FORMATS` e gli eventuali suffissi `2x`.
- Comprende nomi standard numerici e `_thumb`; i placeholder seguono l'espressione regolare corrente per l'ISO.
- Nei prodotti itera tutte le immagini del database e scandisce le rispettive directory tramite `ProductImagePathFactory`.
- Non filtra per shop e non esegue una ricerca generale delle directory orfane.
- Non verifica il risultato di `unlink()`; restituisce `false` se la directory iniziale non esiste, ma il gestore ignora il valore restituito.

La selezione delle miniature da eliminare non coincide con quella degli originali: nella directory principale può essere cancellata una miniatura riconosciuta anche se il suo originale manca. Non perdere questa semantica passando ai batch.

`deleteImagesFromType()` è un'operazione distinta: visita ricorsivamente i percorsi ricevuti e usa già `ImageNotDeletedException` quando `unlink()` fallisce. Non sostituirla automaticamente alla cancellazione preventiva: selezione e attraversamento sono diversi.

### Generazione

`regenerateNewImages()`:

- Nei domini non prodotto usa `scandir()` e originali che corrispondono alla regex corrente per `ID.jpg` o `ID_thumb.jpg`.
- Nei prodotti usa `ProductImageRepository::iterateImagesForThumbnailGeneration()` e `ProductImagePathFactory`.
- Genera soltanto destinazioni per cui `file_exists()` è falso.
- Usa dimensioni e `imageFitment` del tipo, delegando a `ImageManager::resize()`.
- Raccoglie errori per originali mancanti/vuoti o resize falliti.

`src/Core/Image/ImageFormatConfiguration.php` mantiene i formati: JPG sempre incluso, più PNG/WebP/AVIF se configurati. La cancellazione considera tutti i formati supportati, anche quelli non più attivi; la generazione soltanto quelli attivi. Le varianti `2x` riconosciute dalla cancellazione non vengono ricreate dai cicli di generazione esaminati.

`classes/ImageManager.php`:

- `resize()` controlla sorgente e memoria, applica orientamento e fitment, genera e scrive l'immagine.
- Il contenuto di un file con estensione `.jpg` può essere PNG in base a `PS_IMAGE_QUALITY`.
- `write()` usa qualità configurate e scrive direttamente sulla destinazione.
- Dopo la scrittura, `resize()` invoca `actionOnImageResizeAfter` con `dst_file` e `file_type`.

Non aggiungere logica alternativa che deduca il contenuto soltanto dall'estensione o aggiri l'hook.

### Filigrana e placeholder

`regenerateWatermark()` esegue una query sui moduli attivi associati ad `actionWatermark`, poi ripercorre tutte le immagini prodotto. Invoca direttamente `hookActionWatermark` sul modulo, passando `id_image`, `id_product`, `image_type` (i tipi selezionati).

Questa modalità non è equivalente a una generica chiamata `Hook::exec()`. Ordine, selezione dei moduli, numero di invocazioni e parametri vanno preservati. La fase viene eseguita anche se la generazione ha saltato miniature già presenti; non limitarla ai soli file appena creati senza dichiarare una modifica funzionale. Non assumere idempotenza dei moduli.

`regenerateNoPictureImages()` considera tutti i tipi selezionati e tutte le lingue restituite dal repository. Cerca l'originale della lingua nel dominio, poi quello della lingua predefinita e infine `img/noimageavailable.jpg`. Genera soltanto placeholder mancanti nei formati attivi. Restituisce un booleano che indica la presenza di errori.

### Timeout e criticità verificate

- Il costruttore del rigeneratore tenta `max_execution_time = 7200`, legge il valore effettivo e registra l'ora di avvio.
- Alcuni cicli di generazione e filigrana interrompono circa quattro secondi prima del limite PHP.
- Cancellazione e placeholder non hanno un controllo temporale equivalente.
- Questi controlli non proteggono dai timeout HTTP di web server/proxy.
- `regenerateThumbnailsAction()` non controlla `isSubmitted()`/`isValid()` dopo `handleRequest()`. Omissione verificata; l'effetto complessivo sulle protezioni CSRF non è stato dimostrato con una prova runtime.
- Cancellazioni fallite possono lasciare file vecchi che la generazione salta perché esistenti.
- `file_exists()` non verifica l'integrità: file parziali prodotti da un'interruzione possono essere saltati alla ripresa.

## 2. Importazione CSV: distinguere i percorsi

### Percorso BO effettivamente attivo, verificato

`src/PrestaShopBundle/Controller/Admin/Configure/AdvancedParameters/ImportController.php::importAction()` gestisce il primo form Symfony ma inoltra ancora al controller legacy tramite `forwardRequestToLegacyResponse()`. Il redirect alla nuova pagina di configurazione è commentato come WIP.

Il percorso ordinario continua quindi con:

- `controllers/admin/AdminImportController.php`: `ajaxProcessImport()`, `importByGroups()`, metodi per entità, `openCsvFile()` e `closeCsvFile()`.
- `js/admin/import.js`: `importNow()`, inizializzazione e aggiornamento della modale, errori, conferma warning e flag di arresto.
- `admin-dev/themes/default/template/controllers/import/modal_import_progress.tpl`: modale effettivamente usata dal percorso legacy.

Il client invia POST sequenziali con `offset`, `limit`, `validateOnly`, `moreStep` e `crossStepsVars`. Inizia con cinque righe. Misura il tempo e adatta il limite verso cinque secondi, con crescita massima quattro volte e intervallo 5–100.

Il server restituisce `doneCount`, `totalCount` al primo batch della fase, `isFinished`, errori/warning/informazioni e variabili da ritrasmettere. Il completamento usa il numero di righe elaborate rispetto al limite; può richiedere un'ulteriore richiesta se l'ultimo batch è pieno.

Prima si valida, poi si importa. I warning di validazione richiedono conferma; gli errori interrompono la catena. Esistono ulteriori fasi, per esempio gli accessori, indicate con `oneMoreStep` e `moreStepLabel`. Sono presenti avvisi sulla dimensione del POST dovuti allo stato ritrasmesso.

L'arresto imposta un flag e impedisce la prosecuzione tra batch; non annulla le scritture del batch in corso. Gli errori HTTP/JSON hanno una gestione distinta dagli errori funzionali.

Limiti da non copiare: `openCsvFile()` rilegge le righe precedenti per raggiungere l'offset; il client incrementa l'offset di `limit`. Le immagini devono usare il cursore effettivo del server, specialmente quando il budget temporale termina prima del limite numerico.

### Componenti presenti ma non collegati al percorso ordinario

- `admin-dev/themes/new-theme/js/pages/import-data/Importer.ts`: orchestrazione della pagina Symfony; non confonderla con `js/admin/import.js`.
- Nella stessa directory: `ImportProgressModal.js`, `ImportBatchSizeCalculator.ts`, `PostSizeChecker.ts`.
- `src/Core/Import/Importer.php`, configurazioni e vecchi handler migrati: non usarli come base del nuovo sviluppo; il contesto `.ai/Component/Import/CONTEXT.md` li identifica come percorso deprecato/non attivato.
- Nuovo motore: `src/Core/Import/Engine/`, `src/Core/Domain/Import/`, `src/Adapter/Import/Job/` e relativi handler.
- Persistenza: `src/PrestaShopBundle/Entity/ImportJob.php`, `ImportJobStatus.php` e repository; comando `ImportJobPurgeCommand`.

Nel motore nuovo, `ImportJobSequencer::run()` gestisce fasi e budget numerico di unità, senza deadline temporale, porzioni fino a `MAX_UNITS_PER_STEP = 20`, persistenza dei cursori e controllo dello stato tra porzioni. `ContinueImportJobHandler` acquisisce il lock prima di caricare lo stato; `CancelImportJobHandler` usa transizioni condizionali. Il progresso deriva dalle fasi e dalla frazione della fase corrente. Si tratta di codice specifico dell'importazione, non di un framework di job già generico.

### Riutilizzo ragionevole

- `ConfirmModal` già usato dalla pagina immagini.
- Meccanismo di POST sequenziali, arresto cooperativo e presentazione del progresso.
- `ImportBatchSizeCalculator`: proprietà pubbliche consentono minimo uno senza cambiare i default CSV.
- Template comune Bootstrap della modale, come usato da `src/PrestaShopBundle/Resources/views/Admin/Configure/AdvancedParameters/ImportDataConfiguration/Blocks/import_modal.html.twig`.
- Componenti Symfony Cache e Lock già presenti.

Non riutilizzare direttamente `Importer`, `ImportProgressModal` o il template legacy: includono selettori, fasi e azioni specifiche del CSV. Non generalizzarli in questa PR.

## 3. Multistore, CLI e retrocompatibilità

**Verificato:** l'iteratore delle immagini legge `image`, ordinato per `id_image`, senza join/filtro `image_shop`. I percorsi immagine sono condivisi; il comando non contiene `ShopConstraint`. Lingua predefinita, formati, qualità e moduli possono invece dipendere dal contesto/configurazione.

**Approvato:** mantenere l'effetto globale sui file e il contesto iniziale tra richieste; rifiutare continuazioni con contesto cambiato. Non introdurre implicitamente un filtro shop. Per le impostazioni rilevanti valutare una firma della configurazione e un arresto se cambia: uno snapshot dei soli tipi/formati non congela le letture statiche di `ImageManager` o quelle dei moduli.

`src/PrestaShopBundle/Command/RegenerateThumbnailsCommand.php` espone `prestashop:thumbnails:regenerate`, argomento `image`, `image-type` opzionale e `--delete`/`-d`. Invia lo stesso comando CQRS del BO e restituisce successo/errore sincroni. Preservare argomenti, opzioni, messaggi e codici d'uscita. Il rifiuto di una rigenerazione concorrente sarebbe una differenza intenzionale da documentare.

Gli unici call site di produzione trovati per le quattro operazioni complete del rigeneratore sono nel gestore CQRS. I metodi restano comunque pubblici: considerare moduli/decoratori esterni. Estrarre primitive, lasciando i metodi completi effettivamente usati; non modificare le firme esistenti senza necessità.

## 4. Stato temporaneo e protezione dell'esecuzione: progetto approvato

### Componenti disponibili

- `FilesystemAdapter` è già usato, per esempio, in `services/bundle/cache.yml` e `services/extra_property/common.yml`.
- `services/adapter/import.yml` definisce `FlockStore` e `LockFactory` per l'importazione sotto `var/cache/locks/import`, fuori dalla cache del singolo ambiente.
- `ImportJobLock` fornisce il pattern non bloccante. Non riutilizzare il servizio concreto con chiavi dell'importazione.
- `src/Core/Util/CacheClearLocker.php` protegge la pulizia delle cache; non è il lock della rigenerazione.
- `src/Adapter/Order/OrderCreationLock.php` usa lock MySQL nominativi per gli ordini: alternativa esistente, non componente direttamente riutilizzabile per questo processo.

Pool filesystem dedicato, stato e lock fuori da `%kernel.cache_dir%`; scadenza per inattività e pulizia dei dati temporanei. Non usare la sessione: non coordina CLI/altri utenti e, in base all'handler, può trattenere un lock lungo. Non usare tabelle di configurazione come registro del processo né introdurre una tabella di job.

**Precisazione approvata:** directory `%kernel.project_dir%/var/cache/thumbnail_regeneration/state` e `.../locks`, namespace esplicito comune a kernel e ambienti. Definire il pool come servizio `FilesystemAdapter`, senza includerlo nel clearer generale `cache.pool`; le due directory non vanno confuse o cancellate insieme durante un'esecuzione.

**Verificato nel repository:** `config/defines.inc.php` colloca `_PS_CACHE_DIR_` in `var/cache/<env>/`; `LegacyCacheClearer` pulisce quella directory e `FilesystemKernelCacheClearer` il cache dir del kernel. `services.yml` importa `services/adapter/*.yml` in tutti gli ambienti Symfony. `bin/console` usa normalmente `AdminKernel`; il container FO legacy importa solo file selezionati e non `adapter/image.yml`. Non serve aggiungere i nuovi servizi al container FO legacy. Queste evidenze supportano un percorso esterno all'ambiente, non una garanzia contro cancellazioni manuali di tutta `var/cache/`.

Dati minimi: identificativo casuale, dipendente proprietario, contesto, selezione iniziale, dominio/fase/cursore, massimo ID iniziale, contatori, scadenza, progressivo richiesta, batch in corso e ultima risposta. Liste di lavoro immutabili in elementi separati. Non salvare entità Doctrine o cronologie illimitate di messaggi.

**Scadenza/cleanup approvati:** un solo record corrente, con `lastActivity` e scadenza logica dopo 15 minuti di inattività. Pool con lifetime fisico zero: le liste non devono scadere indipendentemente dallo stato in una rigenerazione lunga. Al massimo due liste del dominio corrente (originali non prodotto e cancellazione della directory principale); eliminarle a fine dominio/termine. Conservare logicamente l'ultima risposta terminale per 15 minuti. Prima di un nuovo avvio esplicito, sotto lock e senza prenotazione valida, pulire il pool dedicato e creare il nuovo stato. Nessun cron, nuovo comando di purge o sistema di chunk nella prima versione. A sito inattivo possono restare residui su disco fino al successivo avvio; non sono elaborazioni attive. Il numero di esecuzioni conservate è limitato a una, ma il volume della lista dipende dai file.

Un singolo batch che superi 15 minuti rimane protetto dal lock: controllare la scadenza all'ingresso sotto lock, aggiornare `lastActivity` dopo un batch riuscito e non interpretare il trascorrere del tempo come revoca del processo ancora attivo. Il limite di inattività è una costante approvata, non un nuovo campo BO.

### Concorrenza e duplicati

- Una sola rigenerazione attiva per installazione, senza distinguere shop o domini.
- Lock non bloccante per tutta la richiesta e prenotazione temporanea nello stato tra richieste.
- Ogni avvio usa un identificativo riutilizzato nei retry; ogni continuazione un numero progressivo.
- Sotto lock: verificare proprietario, contesto e sequenza; registrare il batch iniziato prima degli effetti; elaborare; salvare cursore e risposta prima di rispondere.
- Duplicato dell'ultima richiesta completata: restituire la risposta conservata; richieste vecchie/future o estranee: rifiutare senza lavoro.
- Il risultato terminale resta brevemente disponibile; una nuova esecuzione non deve consentire la riattivazione di richieste vecchie.
- Se cache/stato mancano o scadono, non ricostruire automaticamente una fase di cancellazione.
- Se un batch risulta iniziato ma non concluso e il lock non è più occupato, segnalare arresto anomalo; nessun replay automatico di watermark o altri effetti non idempotenti.

La mutua esclusione non rende atomici filesystem, hook e salvataggio della cache: nessuna garanzia di esecuzione esattamente una volta dopo fatal error. Un errore di persistenza deve essere visibile e impedire la prosecuzione.

**Protocollo minimo approvato:** l'avvio è preparatorio, senza cancellazioni/resize, e riserva il run. Il browser genera una chiave di avvio riutilizzata solo per lo stesso tentativo; il server restituisce il run e lo lega al dipendente. Le continuazioni contengono run, progressivo e limite; fase/cursore restano autoritativi sul server. L'avvio duplicato dello stesso tentativo restituisce lo stato corrente; un altro tentativo trova occupato. La garanzia di riconoscimento vale per il record corrente e la sua finestra di conservazione: non esiste uno storico illimitato delle chiavi. Dopo scadenza o sostituzione del record, vecchie continuazioni sono rifiutate; un nuovo avvio richiede un'azione esplicita, senza retry automatico del client.

Scrivere e controllare il risultato del salvataggio del marker prima degli effetti. Se fallisce, non lavorare. Se fallisce il salvataggio finale, non mandare successo né ricostruire il cursore; il marker precedente rende il batch incerto. Anche stato illeggibile/schema invalido è errore, non una richiesta di ripartire. Restituire conflitto per lock occupato/fuori sequenza, errore di stato scaduto per run perso, errore server per persistenza fallita. Codici approvati come riferimento: 409, 410, 500; 422 per form invalido e 403 per permessi/CSRF. Adeguare il formato al comportamento effettivo degli attributi di sicurezza, evitando redirect HTML scambiati per JSON.

Annullamento del proprietario consentito anche se il contesto/configurazione è cambiato: non esegue lavoro sulle immagini e deve poter liberare la prenotazione. Il client lo invia dopo la risposta corrente; se il lock è ancora occupato, non attende e non dichiara un annullamento già completato. Configurazione cambiata o errore funzionale rendono terminale il run; risposta completata conservata, nessuna cancellazione ricominciata.

Anche il gestore CQRS sincrono deve acquisire lo stesso lock, verificare la prenotazione AJAX e rilasciare in `finally`. I percorsi diretti di moduli e altre operazioni sulle immagini non sono automaticamente protetti: definire e documentare il perimetro reale.

**Compatibilità approvata:** il gestore sincrono non crea liste né uno stato di avanzamento; usa soltanto il lock comune e verifica la prenotazione. Un'eventuale dipendenza aggiuntiva nel suo costruttore può essere un ultimo parametro opzionale, preservando i quattro argomenti esistenti, con iniezione esplicita nella definizione DI. La costruzione manuale senza guardia resta fuori dalla garanzia di esclusione. Non introdurre service locator, setter globali o decorator del bus per aggirare il problema. Il grafo resta aciclico: handler batch → processore → rigeneratore/storage; handler sincrono → rigeneratore/storage; storage → pool/lock, mai verso i processori.

**Limiti:** `FlockStore` e filesystem cache locale coordinano una macchina. Su più nodi servono entrambi gli store condivisi; sostituire solo il lock non basta. Non costruire infrastruttura distribuita nella prima PR e non presentare una garanzia multi-nodo non verificata. Upload, eliminazione dei tipi e invocazioni dirette dei moduli non partecipano automaticamente al lock. Anche una cancellazione esterna dello stato/lock non è un evento di ripresa trasparente.

## 5. Paginazione, fasi e batch: progetto approvato

Mantenere per dominio: cancellazione opzionale, generazione, watermark prodotti, placeholder. Saltare le fasi senza lavoro. Non richiamare l'intero comando a ogni batch.

- Prodotti: query `ultimo_id < id_image <= massimo_id_iniziale`, ordine crescente e limite; conteggio iniziale. Nuovi upload oltre il massimo restano per una nuova esecuzione; il massimo non è uno snapshot transazionale e non congela modifiche/cancellazioni né inserimenti forzati sotto il massimo. Fine fase dall'esaurimento della query, non dal raggiungimento del conteggio iniziale; contatori presentati come previsione se i dati cambiano.
- Altri domini: elenco iniziale dei soli originali in cache, comprendendo `_thumb`; cursore sull'elenco stabile. Non cambiare silenziosamente la regex degli originali durante l'estrazione.
- Cancellazione principale: elenco dei file che corrispondono ai criteri attuali, anche senza originale. Cancellazione prodotti: batch sulle directory delle immagini censite. Non ampliare il cleanup agli orfani.
- Watermark: cursore per immagine; tipi e parametri uguali al percorso attuale, dopo la generazione del dominio.
- Placeholder: unità per tipo/lingua; generazione dei formati attivi e fallback invariati.

### Alternative al manifest

Un cursore sull'ultimo nome originale, ordinamento e nuova scansione a ogni richiesta evita gli spostamenti causati dalle miniature, ma ripete attraversamento e ordinamento. Con K batch e N file non offre un costo di scansione proporzionale al solo batch. Gli originali aggiunti/rimossi durante il processo non costituiscono uno snapshot stabile.

Un offset sullo `scandir()` completo o sulla posizione di `DirectoryIterator` non è una soluzione stabile durante le mutazioni. Enumerare soltanto entità SQL cambia la selezione rispetto al filesystem.

La proposta evita un file manifest dedicato, **non la lista di lavoro logica**: elenco in cache, scansionato una volta. Resta un costo di memoria/deserializzazione proporzionale agli originali; misurarlo su directory grandi. Anche l'enumerazione iniziale può essere costosa: non dichiarare l'intera procedura temporalmente limitata senza verifica.

**Semplificazione approvata:** preparare gli elenchi solo all'ingresso nel dominio e prima delle sue cancellazioni; persistirli interamente prima di dichiarare la preparazione riuscita. Non serve un elenco prodotto globale. La scansione può classificare originali e file cancellabili nello stesso passaggio, conservando esattamente i filtri attuali. Dopo l'avvio distruttivo una lista mancante causa arresto, mai nuova enumerazione automatica. La preparazione è un passaggio visibile, eventualmente indeterminato, senza effetti sulle immagini; non può garantire un limite di cinque secondi. Nessun benchmark su cataloghi reali è stato eseguito: se questo costo risulta critico, serve una revisione mirata dell'enumerazione, non l'affermazione che la cache lo abbia eliminato.

### Adattamento dinamico

Riferimento CSV: obiettivo 5.000 ms, crescita massima ×4, limite 5–100. Soluzione approvata per le immagini: iniziare da una unità, minimo uno, massimo iniziale 100, reset per fase e limiti server non aggirabili dal client.

Calcolare usando unità effettivamente elaborate e durata del batch, proteggendo il caso di durata nulla. Il cursore successivo arriva sempre dal server. Se il budget temporale viene raggiunto, è una normale fine batch, non un errore.

**Unità iniziale concordata:** singola immagine sorgente con tutti i tipi e formati interessati. Il cursore di generazione identifica l'immagine o il nome originale, senza indici di tipo/formato; il contatore misura immagini elaborate, non resize. Anche per la filigrana l'unità è l'immagine, con tutti i moduli previsti nell'ordine e nella modalità attuali, preservando eventuali righe ripetute senza deduplicazioni o nuovi ordinamenti impliciti. Placeholder: tipo/lingua; cancellazione principale: file; cancellazione prodotti: immagine/directory. La decisione privilegia comportamento attuale dei prodotti, semplicità dello stato e riutilizzo.

**Alternative valutate e rinviate:** sorgente/tipo, sorgente/tipo/formato e watermark immagine/modulo ridurrebbero il lavoro fra controlli temporali, ma richiedono sottocursori e contatori più complessi. Il codice esegue più resize/moduli per immagine: una singola immagine può superare il tempo obiettivo. Conservare il limite come rischio da verificare; introdurre una suddivisione più fine soltanto in presenza di una necessità concreta rilevata durante sviluppo/verifiche e dopo valutazione della modifica al piano. Nessun sottocursore preventivo, neppure per cancellazione prodotti, senza evidenza della necessità.

Budget approvato aggiornato nel consolidamento: cinque secondi monotoni nel processore, almeno una unità quando c'è lavoro e non vi sono altri errori, controllo prima delle successive e checkpoint ordinario. Nessun calcolo del residuo PHP, margine o timeout specifico batch; il precedente margine è stato esplicitamente abbandonato. Il limite 1–100 resta server-side. Il costruttore del rigeneratore continua a impostare il proprio limite come prima, senza usarlo per dimensionare il batch. Resize e hook non sono preemptibili: una unità può superare cinque secondi e non è garantita l'assenza di timeout PHP/HTTP. **Concordato:** controlli temporali sincroni invariati. Nello step 6 usare la durata browser della richiesta e le unità effettive; nessuna modifica del calcolatore CSV per durata zero, saltare quel calcolo e mantenere il limite corrente; nuova istanza a ogni fase.

## 6. Modale, interruzione ed errori

Soluzione approvata: modale coerente con il CSV, mostrando dominio, fase, barra e contatore della fase corrente, messaggi e pulsanti di arresto/chiusura. Non attribuire pesi arbitrari a cancellazione, resize e hook. Il 100% complessivo è raggiunto soltanto quando tutte le fasi sono concluse. Gestire il totale zero senza divisioni per zero; distinguere immagini esaminate e miniature create.

Interruzione: disabilitare ulteriori invii, aspettare la risposta corrente, inviare annullamento per liberare la prenotazione. Nessun `abort()` HTTP usato come garanzia di arresto PHP. Se il browser scompare, interviene la scadenza della prenotazione; verificare che un batch ancora sotto lock non possa essere affiancato da un altro processo.

Errori funzionali, errori HTTP/JSON e scadenza/perdita dello stato devono avere messaggi distinti. Non adottare retry automatici indiscriminati. Per minimo impatto mantenere l'arresto sugli errori reali, senza introdurre una nuova politica generale di skip-and-continue. Non mostrare messaggi di successo per cancellazioni o salvataggi falliti; inserire i testi come testo, non HTML arbitrario.

Durante la revisione statica del consolidamento sono state segnalate stringhe tecniche in inglese. Nello step 5 verificare quali messaggi raggiungono il BO e distinguere i dettagli diagnostici interni dai messaggi funzionali traducibili. Usare il sistema nativo di traduzione e i domini del core, preservando i dettagli utili e sicuri e senza esporre eccezioni tecniche grezze. Nello step 6 gestire anche i testi propri dell’interfaccia e gli errori lato client secondo le convenzioni esistenti. Nessuna modifica al backend è autorizzata da questa annotazione.

## 7. Eliminazione preventiva e alternativa progressiva

| Aspetto | Preventiva, mantenuta | Progressiva, rimandata |
|---|---|---|
| Front Office | Le miniature eliminate mancano fino alla ricreazione. | Le precedenti restano fino alla sostituzione riuscita. |
| Ripresa | Le destinazioni mancanti individuano il residuo dopo cancellazione completata. | L'esistenza non distingue file vecchi da aggiornati; serve checkpoint o rigenerazione completa. |
| Errore | Può lasciare una destinazione assente. | Con temporaneo e sostituzione corretta può conservare il vecchio file. |
| Obsoleti | Elimina formati supportati disattivati e `2x` riconosciuti per i tipi selezionati. | Richiede cleanup esplicito dopo successo. |
| Complessità | Minore, conserva la semantica attuale. | Overwrite, temporanei, pubblicazione, cleanup, checkpoint e hook. |

La ripresa con eliminazione disattivata non garantisce un aggiornamento completo se la precedente cancellazione è stata interrotta: i vecchi file rimasti vengono saltati. Anche un file parziale già esistente può essere saltato. L'interfaccia/documentazione devono esplicitare questi limiti senza promettere ripresa precisa.

La sostituzione atomica richiederebbe temporaneo nella stessa directory, verifica del risultato e sostituzione senza eliminare prima la destinazione. L'atomicità sarebbe per file, non per l'insieme dei formati, e dipenderebbe dal filesystem. `actionOnImageResizeAfter` riceverebbe il nome temporaneo; il watermark arriva successivamente sui nomi definitivi. Per questo la sostituzione progressiva non è una semplice reinterpretazione dello switch attuale.

## 8. Esito dell'approfondimento: decisioni approvate

L'utente ha approvato tutte le proposte residue dell'ultima revisione il 10 dicembre 2026: approfondimento progettuale completato. Lo stato implementativo successivo è indicato nelle sezioni iniziali di questo documento. Le scelte sono il riferimento modificabile per lo sviluppo. Segnalare e valutare semplificazioni concrete prima di procedere, applicando KISS, DRY, YAGNI, riutilizzo del core, standard PrestaShop e minimo impatto architetturale. Restano valide le alternative rinviate e le verifiche non ancora eseguite.

| Punto | Evidenza verificata | Soluzione approvata e limite |
|---|---|---|
| Base del repository | HEAD aggiunge solo `_contesto/` al `develop` esaminato. | Analisi del sorgente ancora applicabile; annotare separatamente base sorgente e HEAD documentale. |
| Servizi e container | Import globali dei servizi Symfony; CLI normalmente AdminKernel; FO legacy non carica `adapter/image.yml`. | Definizioni condivise sotto `services/adapter/image.yml`, handler nel dominio esistente; nessun caricamento FO legacy. Iniezioni esplicite; verifica del container prevista, non eseguita. |
| Integrazione HTTP/CQRS | `.ai/Component/Controller/CONTEXT.md` richiede il bus per le scritture. L'importazione Symfony contiene un servizio chiamato direttamente, ma è il percorso non attivato/deprecato. | Tre comandi/handler sottili per avvio, batch, annullamento, risultato scalare tipizzato comune. Nessun nuovo aggregato. Più file rispetto al piano iniziale, ma conformità alle istruzioni; non assumere un'eccezione basandosi sul CSV non attivo. |
| Scadenza e pulizia | La pulizia dell'ambiente non include la directory proposta; il pool dedicato può usare lifetime zero come altri pool esistenti. | Scadenza logica 15 minuti, nessun TTL autonomo delle liste, cleanup esplicito del solo pool dati. Residui possibili finché non arriva un nuovo avvio. |
| Lock BO/CLI | Il lock import è non bloccante; la CLI cattura già `Exception` intorno al comando. | Guardia comune all'ingresso del gestore completo, `finally`; costruttore preservato con dipendenza opzionale iniettata da DI. Istanza manuale senza guardia e upload esterni esclusi. |
| Duplicati/errore cache | Salvataggio del progresso separato dagli effetti sulle immagini; nessuna transazione comune. | Marker persistito prima del lavoro, ultimo risultato dopo; batch incerto terminale senza replay. Identificazione dei duplicati limitata al record corrente, non storica. |
| Liste e paginazione | Filesystem diverso da SQL; il filtro di cancellazione non richiede un originale. | Due liste massime per dominio e cursore SQL per prodotti; deserializzazione delle liste ancora lineare. Nessuna misura prestazionale, chunk/file manifest rinviati salvo evidenze. |
| Unità e budget | Cicli annidati tipi/formati e filigrana per più righe modulo. | Concordato: un'immagine con tutti i tipi/formati o tutti i moduli; nessun sottocursore iniziale. Approvati: cinque secondi e limite 1–100. Controlli sincroni invariati, possibile superamento dell'obiettivo da parte di una sola immagine. |
| Configurazione/multistore | `ShopContext` espone constraint, ID shop rappresentativo e gruppo; `Configuration` usa fallback di contesto. `ImageManager` legge chiavi statiche. | Confrontare prima dei batch constraint e shop rappresentativo, chiavi core e metadati sotto elencati; arresto se cambiano, senza forzare un contesto storico. Annullamento comunque possibile. |
| Test e compatibilità | I tre test attuali del gestore mockano il rigeneratore e provano solo categorie senza eliminazione. | Negli step 2–6 estendere i test esistenti o aggiungere solo i casi minimi per funzionalità nuove e rischi concreti; revisione statica di Codex, comandi e istruzioni per esecuzione dell'utente. Step 7: completamento necessario e revisione complessiva. Nessun test creato o eseguito nella progettazione. |

### Firma minima della configurazione approvata

Confrontare valori effettivi nel contesto iniziale di `PS_IMAGE_FORMAT`, `PS_IMAGE_QUALITY`, `PS_PNG_QUALITY`, `PS_JPEG_QUALITY`, `PS_WEBP_QUALITY`, `PS_AVIF_QUALITY`, `PS_IMAGE_GENERATION_METHOD`, `PS_LANG_DEFAULT`; tipi selezionati con ID, nome, dimensioni, fitment e domini; lingue con ID/ISO. Usare array scalari canonici, nessuna entità serializzata o nuova classe generica di fingerprint. Confrontare l'elenco completo applicabile se la selezione è «tutti», per rilevare anche nuovi tipi. Ricostruire i dati effettivi a ogni richiesta, prima degli effetti, preservando i fallback; non usare un hash delle sole chiavi esplicite di uno shop.

Per il watermark, acquisire la lista all'ingresso della fase e verificarne la composizione prima dei batch, preservando molteplicità e ordine di esecuzione acquisito. Nessuna firma universale delle configurazioni dei moduli: resize hook e watermark possono leggere dati arbitrari. Non congelare né scansionare le configurazioni di tutti i moduli. Cambiamenti ai sorgenti, agli hook o al codice durante un batch restano una concorrenza esterna non atomica; documentare il limite, senza promettere isolamento.

### Validazione, cancellazione e compatibilità: precisazioni

Confermata l'opportunità di correggere entrambe nella prima PR. Per il form aggiungere controlli di validità prima di leggere/eseguire; nessuna migrazione del form rigenerazione al sistema delle configurazioni key/value, perché non salva una configurazione. Permesso `update` di `AdminImages` preservato anche se lo switch cancella file; non aggiungere silenziosamente un requisito `delete` diverso da quello attuale. CSRF e proprietà del run verificati a ogni azione; sicurezza demo da applicare secondo le convenzioni BO.

La mancanza di directory resta errore nel flusso completo, dove la generazione già fallisce; non serve un nuovo albero di eccezioni. Non anticipare il controllo degli originali nel ramo non prodotto quando tutte le destinazioni esistono: oggi vengono saltate prima di tale verifica. Non saltare il watermark soltanto perché non ci sono nuovi resize o perché l'elenco dei tipi è vuoto: l'array passato ai moduli fa parte del comportamento attuale. Il refactoring non deve aggiungere nuove deduplicazioni, filtri shop o validazioni delle coppie dominio/tipo senza dichiararle.

### Dipendenze locali: criticità risolta, verifica delle versioni

**Verificato il 10 dicembre 2026 dopo l'aggiornamento dell'utente:** confronto completo per nome/versione fra `composer.lock` (`packages` e `packages-dev`) e `vendor/composer/installed.json`. Tutti i 286 pacchetti previsti risultano installati nella versione richiesta, senza pacchetti mancanti, versioni discordanti o pacchetti aggiuntivi. In particolare `symfony/cache` è v6.4.52 e `symfony/lock` v6.4.51 in entrambi i file. Il precedente vendor v6.4.50 era disallineato; la criticità ambientale è ora **risolta**.

La verifica riguarda i metadati delle versioni, non l'integrità di ogni file vendor, i requisiti della piattaforma o il funzionamento runtime. Nessuna installazione, modifica di dipendenze/lockfile o esecuzione di test in questa attività. Le precedenti letture ausiliarie del vendor illustravano deserializzazione completa, scrittura tramite temporaneo, `prune()` esplicito e lock `FlockStore` senza scadenza temporale; non sostituiscono le verifiche implementative. L'esclusione proposta non dipende dall'atomicità multi-elemento della cache: tutti gli accessi partecipano al medesimo lock e controllano gli esiti delle scritture.

### Verifiche rinviate, non punti dichiarati risolti con misure

**Strategia aggiornata e concordata:** negli step 2–6 creare o aggiornare esclusivamente test semplici, mirati e realmente necessari ai comportamenti modificati e ai rischi concreti di regressione, riutilizzando infrastrutture PrestaShop. Gli elenchi dell'analisi sono rischi da valutare, non una richiesta di testare ogni combinazione. Evitare mock complessi, framework o astrazioni dedicate, duplicazioni e copertura fine a sé stessa; preferire il livello minimo sufficiente, con file/lock reali soltanto quando necessari.

Codex revisiona staticamente codice e test e fornisce comandi esatti, prerequisiti e istruzioni manuali con risultati attesi. Non esegue autonomamente test automatici o verifiche funzionali: li esegue l'utente. Lo step 7 completa i test necessari e la revisione complessiva, raccogliendo gli esiti delle verifiche dell'utente. Distinguere sempre test creati/aggiornati, ancora da eseguire ed effettivamente eseguiti con esito verificato; le evidenze statiche non sono prove runtime né test superati.

Confermare durante l'implementazione: compilazione dei container, firma finale delle classi nuove, capienza/tempi delle liste, resize e hook costosi, permessi comuni utente web/CLI, funzionamento della guardia opzionale tramite DI, errori cache e lock, timer e conteggi con modifiche concorrenti. Le verifiche runtime non sono state eseguite da Codex; non eseguire autonomamente test o benchmark. Gli step 2–4 sono implementati e revisionati staticamente; endpoint e client restano futuri. Test e verifiche funzionali restano dell'utente.
