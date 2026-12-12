# Mappa tecnica del flusso di esecuzione

| Riferimento | Valore |
|---|---|
| Data | 2026-12-12 |
| Branch | `improvement/batch-thumbnail-regeneration` |
| Base PR | `61a8cbef88aaecd49b7317a0add100785577ebf5` |
| HEAD consultato | `83fc0edb0e69dd1c8f1b4fc5b012ee7b99e5d341` |
| Fonte | Sorgente locale: ricostruzione statica delle chiamate, senza esecuzioni. |
| Perimetro | Frontend, catena HTTP/CQRS, stato, primitive immagini, sincrono e CLI. |
| Stato | Documento descrittivo; step 7 aperto, step 8 non avviato. |

Legenda rispetto alla base PR: **N** = file nuovo; **M** = file preesistente modificato; **R** = componente preesistente riutilizzato. In un file M possono convivere metodi nuovi e preesistenti.

Comportamento e limiti: [99_FUNZIONAMENTO_RIGENERAZIONE.md](99_FUNZIONAMENTO_RIGENERAZIONE.md). Comandi, checklist ed esiti di validazione: esclusivamente [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md).

## 1. Architettura e collegamenti

```mermaid
flowchart TD
  Twig["Twig: pagina, form, modale"] --> Entry["index.ts: document ready"]
  Entry --> UI["initThumbnailRegenerationUI"]
  UI --> Client["ThumbnailRegenerator: richieste sequenziali"]
  Client -->|POST AJAX| Route["Routing Symfony: START / BATCH / CANCEL"]
  Route --> Security["Sicurezza BO e AdminSecurity"]
  Security --> Controller["ThumbnailRegenerationController"]
  Controller -->|dispatchCommand| Bus["MessengerCommandBus.handle"]
  Bus --> Commands["Comandi CQRS → handler.handle"]
  Commands --> Processor["ThumbnailRegenerationProcessor"]
  Processor --> Storage["ThumbnailRegenerationStorage"]
  Storage --> Lock["LockFactory → FlockStore"]
  Storage --> Cache["FilesystemAdapter: stato e liste"]
  Processor --> Repos["Repository immagini, tipi, lingue + configurazione"]
  Repos --> DB[(Database)]
  Processor --> Regen["ImageThumbnailsRegenerator: primitive condivise"]
  Regen --> Core["ProductImagePathFactory / ImageManager / Module / Db"]
  Regen --> FS[(File system immagini)]
  Core --> FS
  Core --> DB
  Processor -->|array → ThumbnailRegenerationState| Controller
  Controller -->|JSON HTTP| Client
  Client -->|eventi| UI
```

| Collegamento | Implementazione effettiva |
|---|---|
| Controller → bus | [PrestaShopAdminController::dispatchCommand()][admin-controller] → `CommandBusInterface::handle()`; alias in [command_bus.yml][bus-config] verso [MessengerCommandBus][bus]. Esecuzione nella richiesta, nessun worker batch. |
| Comando → handler | Servizi in [image_settings.yml][handler-config]; attributi `#[AsCommandHandler]` registrati da [CommandAndQueryRegisterPass][handler-register]. Il bus restituisce il risultato e riporta l'eccezione originale dell'handler. |
| Controller → DI | Risorsa di namespace in [services/bundle/controller.yml][controller-config]: autowire, autoconfigure, pubblico; `LoggerInterface` selezionato con `#[Autowire(service: 'logger')]`. |
| Processore → storage | Servizi in [services/adapter/image.yml][adapter-config]: pool dedicato, `FlockStore`, `LockFactory`, storage e processore. |
| Confine HTTP | Tre POST; prefisso `/image-settings` da [_design.yml][design-routes], suffissi da [routing/image_settings.yml][routes]. URL effettivi generati da Twig con `path()`. |

## 2. Inizializzazione frontend

### Origine degli elementi e dei dati

| Produttore | Dati/elementi | Consumatore |
|---|---|---|
| [ImageSettingsController::indexAction()][image-controller] (M, percorso pagina preesistente) | `createForm(RegenerateThumbnailsType::class)` → `regenThumbnailsForm->createView()`; render della pagina | [index.html.twig][page] |
| [RegenerateThumbnailsType][form-type] (R) | Campi `image`, `image-type`, `erase-previous-images`; `data-formats` delle scelte da `ImageTypeChoiceProvider`; token CSRF del form | [form-regenerate-thumbnails.html.twig][form-template] |
| Form Twig (M) | `form[name=regenerate_thumbnails]`, `#regenerate-thumbnails-button`, `data-start-url`, `data-batch-url`, `data-cancel-url`, `data-token`, messaggi tecnici/conferme; action sincrona conservata | `initThumbnailRegenerationUI()` |
| [regeneration_progress_modal.html.twig][modal-template] (N), incluso dalla pagina (M) | `#thumbnail-regeneration-progress`, `.js-thumbnail-labels`, dizionari `data-domain-labels`/`data-phase-labels`, barra, dettagli, stato, Stop e Chiudi | UI; testi tradotti da Twig e dati JSON escapati per attributi HTML |
| Pagina Twig | Caricamento di `image_settings.bundle.js`; include della modale basata sul popup Bootstrap del core | Entry point [index.ts][entry] (M) |

```text
index.ts → document ready
├─ Grid('image_type') + estensioni della griglia preesistenti
│  (filtri, reset, reload, export SQL, sorting, row/bulk actions, checkbox, colonne)
└─ initThumbnailRegenerationUI()                         [N]
   ├─ Recupera form, pulsante, select immagine/tipo e .form-group
   ├─ Legge $selectImage.data('formats'); filtra i tipi al change
   ├─ Recupera modale, etichette, barra, dettagli, stato e pulsanti
   ├─ new ThumbnailRegenerator({startUrl, batchUrl, cancelUrl, token, technicalError})
   ├─ Registra eventi del rigeneratore (§ 8)
   └─ Registra submit, click Stop/Chiudi e hide.bs.modal
```

| Gestore UI in [thumbnail-regeneration-ui.ts][ui] | Effetto |
|---|---|
| `change` della select immagine | Ripristina tipo `0`; mostra i tipi compatibili; nasconde il gruppo tipo per `all`. |
| `submit` del form | `preventDefault()`; guardie `confirming`/`isRunning()`; `showConfirmation()` → dopo chiusura confermata, `start($form.serializeArray())`. |
| Click Stop | `regenerator.stop()`: registra intenzione; non annulla AJAX. |
| Click Chiudi / `hide.bs.modal` | Chiude la modale solo quando `isRunning()` è falso. |
| `showConfirmation()` | Usa `ConfirmModal`: callback effettiva dopo chiusura; impedisce conferme concorrenti. |
| `afterProgressHidden()` | Attende la chiusura della modale progresso prima della conferma di annullamento precedente; gestisce anche la transizione di apertura Bootstrap. |
| `beforeUnload` | Aggiunto durante l'operazione; rimosso dal solo proprio listener in `settled`. Nessuno stato del run persistito nel browser. |

## 3. START: dal submit alla prenotazione

| # / lato | File, componente e chiamata | Responsabilità / dati |
|---|---|---|
| 1 · client | [UI][ui] → `showConfirmation()` → [ThumbnailRegenerator::start()][transport] | Dopo conferma del pulsante; riceve i campi serializzati, imposta `running`, emette `started`. |
| 2 · client | `start()` → `crypto.getRandomValues()` → `request(startUrl, …)` | Genera `requestId` esadecimale di 32 caratteri; aggiunge i campi form. `request()` aggiunge `_token`, invia POST con dati form via `$.ajax` e attende una risposta JSON. |
| 3 · server | [Route][routes] `admin_image_settings_thumbnail_regeneration_start` | `/regenerate-thumbnails/start`; `startThumbnailRegenerationAction`; `_legacy_controller: AdminImages`, `_format: json`. |
| 4 · server | Sicurezza BO → [AdminSecurityListener][admin-security] | Attributo `AdminSecurity`: permesso `update` su `request.get('_legacy_controller')`, `jsonResponse: true`; diniego gestito da [AccessDeniedListener][access-denied]. |
| 5 · server | [Controller][controller] → `thumbnailRequestError()` | Blocca demo; verifica `_token` stringa con ID CSRF `thumbnail_regeneration`. Errore: HTTP 403. |
| 6 · server | `isThumbnailIdentifier()`; `createForm()` → `handleRequest()` → `isSubmitted()`/`isValid()` | `requestId` valido; form originale riutilizzato con sue scelte, vincoli e proprio token CSRF annidato. Errore input/form: HTTP 422. |
| 7 · server | `thumbnailCommandResponse(new StartThumbnailRegenerationCommand(…))` | Identità impiegato, `ShopConstraint` e shop rappresentativo provengono dal contesto server; selezione dal form. |
| 8 · server | `dispatchCommand()` → bus → [StartThumbnailRegenerationHandler::handle()][start-handler] | Invoca [processore][processor] `start()`; avvolge l'array in `ThumbnailRegenerationState`. |
| 9 · server | `start()` → `ImageDomain::from()`; eventuale `ImageTypeId`; `storage.acquire()` | Determina i domini selezionati; acquisisce lock non bloccante condiviso. |
| 10 · server | `loadConfiguration()` → `storage.start()` | Memorizza selezione con fingerprint, contesto e proprietario; riusa START identico non scaduto, oppure verifica disponibilità e crea stato iniziale. Nessuna immagine elaborata. |
| 11 · server | `response()` → DTO → controller `toArray()` → `JsonResponse` | `runId`, `sequence: 0`, `status: running`, `nextPhase: prepare`; lock rilasciato nel `finally` del processore. |
| 12 · client | `request()` → `progress(state)` → ciclo `start()` | Valida risposta; UI mostra il checkpoint; se `running`, avvia BATCH. In errore: `failed` oppure `conflict`, poi `settled`. |

Ordine dei domini di `ImageDomain::getDomainsWithThumbnails()`: `categories` → `manufacturers` → `suppliers` → `products` → `stores`; selezione singola = sottoinsieme di un dominio.

## 4. BATCH: checkpoint, effetti e richiesta successiva

### Client → server

| # | Lato client: [ThumbnailRegenerator::start()][transport] |
|---|---|
| 1 | Legge `nextDomain:nextPhase` del checkpoint; al cambio azzera il calcolatore e riparte con `limit = 1`, minimo 1 e massimo 100. |
| 2 | `calculator.markImportStart()` → `request(batchUrl, {runId, sequence: state.sequence + 1, limit})`. |
| 3 | Dopo l'invio, prima dell'attesa: emette `phaseStarted(nextDomain, nextPhase)` solo al cambio. La UI presenta la fase richiesta senza attribuirle i contatori precedenti. |

| # | Lato server: catena effettiva |
|---|---|
| 4 | Route `admin_image_settings_thumbnail_regeneration_batch`, POST `/regenerate-thumbnails/batch` → [controller][controller] `regenerateThumbnailsBatchAction()`. Stessi attributi legacy/JSON e controlli `AdminSecurity`, demo, CSRF dello START. |
| 5 | Verifica `runId`, `sequence` intera ≥ 1, `limit` intero 1–100 → `RegenerateThumbnailsBatchCommand` con impiegato e contesto server. |
| 6 | `dispatchCommand()` → bus → [RegenerateThumbnailsBatchHandler::handle()][batch-handler] → [processore][processor] `runBatch()`. |
| 7 | `hrtime(true)` → `storage.acquire()` → `storage.beginBatch()`: legge e valida stato, ID, scadenza, proprietario; applica il protocollo sotto riportato. |
| 8 | Nuovo batch: persiste `sequence` e `inProgress: true` **prima** di configurazione ed effetti. Il lock resta acquisito fino alla fine della richiesta. |
| 9 | `loadConfiguration()` confronta il fingerprint; `prepare()` oppure `processPhase()` lavora su una sola fase. Cursore, contatori e primo errore recuperabile aggiornati per unità. |
| 10 | Conserva `reportedProgress` della fase elaborata; a fase finita controlla `generationError`, poi `advance()` determina fase/dominio successivi o completamento. |
| 11 | `result()` forma il checkpoint restituito; `nextDomain`/`nextPhase` provengono dal progresso dopo la transizione. |
| 12 | `storage.completeBatch()` salva progresso, risultato, stato, `inProgress: false`, attività; stato terminale → rimuove le liste prima del salvataggio finale. Il fallimento del checkpoint propaga. |
| 13 | `finally`: rilascio lock; handler → DTO → controller → JSON (HTTP 200 se non fallito). |

### Protocollo di `ThumbnailRegenerationStorage::beginBatch()` (ordine rilevante)

```text
requireState(): runId + record valido + inattività < 900 s + proprietario
├─ inProgress già true → failAndThrow(PROCESS_INTERRUPTED); nessun effetto ripetuto
├─ sequence > 0 e:
│  ├─ sequence == ultima sequence
│  └─ oppure stato terminale e sequence == ultima sequence + 1
│     → restituisce stato salvato; processore esce prima di configurazione/immagini
├─ stato non running oppure sequence != ultima sequence + 1 → INVALID_SEQUENCE
├─ contesto diverso → failAndThrow(CONTEXT_CHANGED)
└─ scrive nuovo marker preventivo → consente elaborazione
```

### Server → client

| # | Lato client |
|---|---|
| 14 | `await response` → validazione in `request()` → `calculator.markImportEnd()` → evento `progress(state)`. |
| 15 | UI: etichette da `domain`/`phase` confermati; barra `processed / total`, percentuale limitata a 0–100; totale zero = presentazione indeterminata durante `running`. |
| 16 | Se `batchCount > 0` e durata client > 0: [ImportBatchSizeCalculator::calculateBatchSize()][calculator] calcola il prossimo limite (obiettivo 5 s, accelerazione massima ×4, limiti 1–100). Usa il tempo client, non `durationMs` del server. |
| 17 | `running` → nuova iterazione, preceduta dal controllo Stop; terminale → `finished`/`cancelled`; errore → `failed`; sempre `settled`. Nessun retry automatico. |

Il processore limita il batch a 1–100 unità e controlla un budget di 5 secondi **fra** unità, dopo almeno una: non interrompe una singola immagine o un hook. `prepare` non usa questo ciclo.

## 5. Chiamate per fase

Punto comune: [ThumbnailRegenerationProcessor::runBatch()][processor] → `loadConfiguration()` → `prepare()` oppure `processPhase()` → [ImageThumbnailsRegenerator][regenerator].

| Fase | Altre entità | Prodotti | Primitive / destinazione |
|---|---|---|---|
| `prepare` | `ImageDomain::getDirectory()` → `getOriginalImageNames()`; se erase, `getThumbnailNames()` | Lista originali vuota; se erase, miniature della radice; [repository][product-repository] `getThumbnailGenerationBounds()` | `is_dir`, `scandir` e filtri nomi; DBAL `MAX(id_image)`, `COUNT(*)`; `storage.storeLists()` salva liste del solo dominio corrente. |
| `delete_root` | `processPhase()` → `deleteThumbnail(directory + nome)` dalla lista `thumbnails` | Stesso percorso per la radice prodotti | `file_exists` → `unlink`; file già assente accettato, fallimento persistente = eccezione. |
| `delete_products` | Non prevista | `getImagesForThumbnailGeneration()` → `deleteProductImageThumbnails(ImageId, types)` | [ProductImagePathFactory][path-factory] `getImageFolder()` → `getThumbnailNames(…, true)` → `deleteThumbnail()`. |
| `generate` | Lista `originals` → `regenerateImage(directory, nome, types)` | Query per ID → `regenerateProductImage(ProductImageForThumbnailGeneration, types)` | Formati da `ImageFormatConfiguration`; path prodotti da `getPath()`/`getPathByType()`; destinazione mancante → `resizeImage()`. Errori restituiti come array, gestiti dal processore. |
| `watermark` | Non prevista | `getWatermarkModules()` → query moduli attivi per hook `actionWatermark`; query immagini per ID → `regenerateImageWatermark(image, modules, types)` | `Module::getInstanceByName()` → verifica callable → `call_user_func(…hookActionWatermark, dati immagine)`. Invocazione diretta del metodo modulo, non `Hook::exec('actionWatermark')`. |
| `placeholders` | Coppie tipo × lingua → `regenerateNoPictureImage(directory, type, language, defaultLanguage)` | Stessa primitiva, nella radice prodotti | Originale ISO lingua → ISO lingua predefinita → `_PS_IMG_DIR_/noimageavailable.jpg`; formati → destinazione mancante → `resizeImage()`. Restituisce `true` se ci sono errori. |

```text
ImageThumbnailsRegenerator::resizeImage()
└─ ImageManager::resize()                                  [R: classes/ImageManager.php]
   ├─ lettura / ridimensionamento / ImageManager::write() → file immagine
   └─ Hook::exec('actionOnImageResizeAfter', dst_file + file_type)
```

| Dettaglio del ciclo | Implementazione |
|---|---|
| Selezione prodotti | `id_image > cursor AND id_image <= maximumId`, ordine ID crescente, limite 1–100; DTO con `ImageId` e `ProductId`. Query globali come il percorso storico, senza filtro shop. |
| Cursore | Prodotti: ultimo ID immagine; liste non prodotto: indice; placeholder: indice lineare, `intdiv(cursor, count(languages))` per tipo e resto per lingua. |
| Fine query prodotti | `batchCount == available && available < limit`; può occorrere un batch vuoto conclusivo. |
| Errori recuperabili in `generate` | Continua le immagini successive anche nei batch seguenti; conserva solo il primo messaggio in `progress.generationError`, troncato a 1024 caratteri UTF-8. A fine generazione fallisce prima di `advance()`. |
| Errori non recuperabili | Eccezioni gestite dal processore → checkpoint fallito immediato; eccezioni inattese → propagazione, marker preventivo ancora incerto. |
| Fasi successive | `advance()`: `prepare` → eventuali cancellazioni → `generate` → eventuale `watermark` prodotti → `placeholders`. Salta watermark senza moduli e fasi non SQL a totale zero. |
| Cambio dominio | `clearLists()` → nuovo `domainIndex`, progresso iniziale `prepare`; nessun lavoro sul dominio successivo nella stessa richiesta. |
| Watermark | Moduli acquisiti alla transizione; ogni batch watermark verifica che la lista sia identica prima degli effetti. |

`processPhase()` richiede entrambe le liste salvate anche nelle fasi SQL: se mancano, errore storage; non le ricostruisce da una nuova scansione.

## 6. CANCEL: due ingressi frontend

### Stop del run attivo

```text
Click Stop → UI → ThumbnailRegenerator.stop()
  → stopRequested = true; evento stopping; pulsante disabilitato
  → richiesta START/BATCH eventualmente in corso termina normalmente
  → se risposta ancora running: al giro seguente request(cancelUrl, runId)
  → CANCEL server (catena comune sotto)
  → progress → cancelled → settled
```

Se il batch restituisce già `finished`, prevale il completamento; se fallisce, percorso `failed`. Stop non esegue abort della richiesta e non annulla gli effetti già prodotti.

### Run precedente dopo refresh/abbandono

```text
Nuovo START → HTTP 409 PROCESS_ALREADY_RUNNING
  → cancellableRunId soltanto se proprietario del run riservato
  → request() valida URL/codice/status/ID → evento conflict(runId)
  → UI memorizza ID; settled chiude progresso → afterProgressHidden()
  → showConfirmation() → conferma e chiusura → ThumbnailRegenerator.cancel(runId)
  → started(true) → stopping → richiesta CANCEL immediata
  → progress → cancelled (oppure failed) → settled
```

La UI usa notifiche native per questa cancellazione separata; non apre la modale progresso. Un lock già occupato può impedire lo START prima della lettura del proprietario: in quel caso non è esposto un ID cancellabile.

### Catena server comune

| Passo | Chiamata / dati |
|---|---|
| HTTP e sicurezza | Route `admin_image_settings_thumbnail_regeneration_cancel`, POST `/regenerate-thumbnails/cancel` → `cancelThumbnailRegenerationAction()`; permesso `update`, demo, CSRF, validazione `runId`. |
| CQRS | `CancelThumbnailRegenerationCommand(runId, employeeId)` → bus → [CancelThumbnailRegenerationHandler::handle()][cancel-handler]. |
| Processore/storage | `cancel()` → `storage.acquire()` → `storage.cancel()` → `requireState()` con scadenza/proprietario; nessun confronto shop corrente. |
| Persistenza | Già `cancelled`: restituisce il record. Altro stato terminale: `INVALID_SEQUENCE`. Run attivo: stato `cancelled`, marker false, risultato minimo, attività aggiornata, liste rimosse e record salvato. |
| Ritorno | `response()` → DTO → JSON → client; rilascio lock nel `finally`; nessun rollback delle immagini. |

## 7. Errori e percorsi alternativi

| Caso | Responsabile → percorso | Risposta / client |
|---|---|---|
| Permesso BO negato | `AdminSecurityListener` → `AccessDeniedListener`, prima dell'azione | HTTP 403, payload nativo `{status: false, message}`; `request()` legge `message` → `failed`. |
| Demo / token invalido | Controller `thumbnailRequestError()` | HTTP 403, `errorCode: 3`; nessun dispatch. |
| Input / form invalido | Controller | HTTP 422, `errorCode: 0`; nessun dispatch. |
| Rigenerazione già attiva | `acquire()` oppure `assertAvailable()` | HTTP 409, codice 1; eventuale `cancellableRunId` solo START e proprietario → `conflict`, altrimenti `failed`. |
| Stato assente/scaduto/ID diverso | Storage `requireState()` | HTTP 410, codice 2; nessuna ripresa automatica. |
| Proprietario diverso | Storage `assertOwner()` | HTTP 403, codice 3. |
| Duplicato completato | Storage `beginBatch()` → stato già salvato | Riporta checkpoint senza rieseguire effetti; se era fallito, controller restituisce il relativo errore HTTP. |
| Sequenza non valida | Storage `beginBatch()` / `cancel()` | HTTP 409, codice 4; nessuna elaborazione. |
| Marker rimasto preventivo | Storage `beginBatch()` → `failAndThrow()` | HTTP 409, codice 5; run fallito, liste rimosse, nessuna riesecuzione degli effetti incerti. |
| Checkpoint finale non salvato | `completeBatch()` propaga; `finally` rilascia lock | HTTP 500, codice 6; marker precedente resta incerto. Richiesta successiva segue il caso precedente, se persistenza disponibile. |
| Configurazione / contesto mutati | Contesto: storage; fingerprint: processore; moduli watermark: `processPhase()` | HTTP 409, codice 7; run fallito. I duplicati riconosciuti tornano prima di questi confronti. |
| Generazione recuperabile | Primitive → array errori → `generationError`; fine fase → eccezione di scrittura gestita | HTTP 500 al termine della fase; immagini successive comunque elaborate; nessuna fase seguente. |
| Altra eccezione gestita / inattesa | Processore salva fallimento per eccezioni dominio previste; controller intercetta anche `Throwable` | Log tecnico server, messaggio tradotto per il client; generico HTTP 500 se non mappato. |
| Errore HTTP/rete/JSON/protocollo | `ThumbnailRegenerator.request()` → `responseErrorMessage()` o errore tecnico | `failed` → `settled`; nessun retry e nessun CANCEL automatico. Lo stato server dipende dal punto raggiunto dalla richiesta. |

`thumbnailCommandResponse()` registra gli errori tecnici prima di sostituirli con messaggi tradotti tramite `thumbnailErrorMessage()`; `thumbnailErrorStatus()` determina lo status HTTP. Il client rifiuta anche un payload `status: failed` ricevuto con HTTP 200.

## 8. Dati scambiati ed eventi

### Richieste POST

| Richiesta | Produttore → consumatore | Parametri |
|---|---|---|
| Tutte | `request()` → `thumbnailRequestError()` | `_token`: CSRF batch, ID `thumbnail_regeneration`. |
| START | Form serializzato + `start()` → controller / `RegenerateThumbnailsType` | `requestId` (32 hex minuscoli); `regenerate_thumbnails[image]`, `[image-type]`, `[erase-previous-images]`, `[_token]` (CSRF form). |
| BATCH | Ciclo `start()` → controller → comando | `runId` (32 hex), `sequence` ≥ 1, `limit` 1–100. |
| CANCEL | Ciclo dopo Stop oppure `cancel(runId)` → controller → comando | `runId`; senza sequenza e senza selezione form. |
| Contesto non trasmesso dal client | `EmployeeContext` / `ShopContext` → comandi → processore/storage | Impiegato; per START/BATCH: shop rappresentativo e `ShopConstraint`. |

### Risposte JSON

| Campi | Produttore | Consumatore / significato |
|---|---|---|
| `runId`, `sequence`, `status` | Processore `result()` / `response()`; storage autorevole per replay | Client: identificazione, prossimo numero, ciclo `running` o termine `finished`/`cancelled`/`failed`. |
| `domain`, `phase`, `processed`, `total` | Checkpoint elaborato, conservato in `result` | UI: etichette e contatori confermati, anche quando il progresso interno è già passato al dominio seguente. |
| `nextDomain`, `nextPhase` | Progresso dopo `advance()` | Client: chiave del calcolatore e `phaseStarted`; il server resta autorevole sulla fase da eseguire. |
| `batchCount`, `durationMs`, `phaseFinished` | Processore | Unità elaborate, tempo server in ms, fine fase. Client usa `batchCount` per adattamento con il proprio tempo; `durationMs` non guida il limite. |
| `errorCode`, `errors` | Processore/storage → controller | Codice protocollo e messaggi pubblici; dettagli originali nel log server. |
| Errore breve: `status`, `errorCode`, `errors`, eventuale `cancellableRunId` | Controller in errore input/eccezione | Client: fallimento o proposta annullamento precedente; non è un checkpoint completo. |

`ThumbnailRegenerationState::toArray()` trasporta l'array senza rimappatura. `response()` combina valori iniziali/progresso e ultimo risultato, imponendo ID, sequenza e stato del record; per cancellazione/interruzione completa così il risultato minimo persistito.

### Stato persistito e liste

| Campo / chiave | Scrittore → lettore | Contenuto |
|---|---|---|
| `state.version`, `runId`, `requestId`, `employeeId` | `storage.start()` → validazione storage | Protocollo versione 1; ID run casuale server, ID richiesta client, proprietario. |
| `state.context` | Processore `shopContext()` → storage | `shopId`, `constraintShopId`, `constraintGroupId`, `strict`; confronto stretto nei nuovi batch. |
| `state.selection` | Processore `start()` → `loadConfiguration()` / fasi | `domains`, `imageTypeId`, `erasePreviousImages`, `fingerprint`. |
| `fingerprint` | `loadConfiguration()` → confronto a ogni nuovo batch | Configurazione effettiva immagini, tipi con metadati/ordine, lingue ID/ISO; repository e `ShopConfigurationInterface` riutilizzati. |
| `state.status`, `sequence`, `inProgress`, `lastActivity` | Storage → protocollo batch/cancel/start | Stato, ultima sequenza, marker preventivo, attività per scadenza dopo 900 s. |
| `state.progress` | Processore → `completeBatch()` → batch successivo | `domainIndex`, `phase`, `cursor`, `processed`, `total`; dopo prepare: `maximumId`, `imageCount`, `thumbnailCount`, `modules`; eventuale `generationError`. |
| `state.result` | `completeBatch()` / cancellazione / fallimento → `response()` | Ultimo checkpoint restituibile; cancel/interruzione salvano risultato minimo. |
| `originals`, `thumbnails` | `storeLists()` → `loadLists()` | Due liste del dominio corrente; `clearLists()` a transizione dominio o termine. |

Persistenza: pool PSR-6 `FilesystemAdapter`, namespace `thumbnail_regeneration`, directory base `var/cache/thumbnail_regeneration/state`; `expiresAfter(null)`, scadenza logica verificata dallo storage. Lock: risorsa `thumbnail-regeneration`, `FlockStore` in `var/cache/thumbnail_regeneration/locks`. Entrambi fuori dalle cache di ambiente; nessuna tabella di processo nel DB.

### Eventi di `ThumbnailRegenerator` → UI

| Evento / argomenti | Origine | Gestore UI |
|---|---|---|
| `started` / `started(true)` | `start()` / cancellazione separata | Aggiunge `beforeUnload`; memorizza e disabilita controlli abilitati; per il run attivo inizializza e apre progresso, per quello precedente evita la modale. |
| `phaseStarted(domain, phase)` | Dopo invio BATCH, solo al cambio | Etichetta fase richiesta e barra indeterminata; ignorato per cancellazione separata. |
| `progress(state)` | START/BATCH/CANCEL confermati | Checkpoint e barra; ignorato visivamente per cancellazione separata. |
| `stopping` | `stop()` oppure `cancel()` | Disabilita Stop e mostra attesa, salvo cancellazione separata. |
| `finished` | Ciclo terminato con `finished` | Successo, reset form e aggiornamento select. |
| `cancelled` | CANCEL confermato | Avviso nella modale oppure notifica nativa per run precedente. |
| `conflict(runId)` | START con ID cancellabile validato | Memorizza ID; prepara conferma dopo `settled` e chiusura progresso. |
| `failed(message)` | Errore intercettato | Testo nella modale oppure notifica nativa per cancellazione separata. |
| `settled` | `finally` di `start()`/`cancel()` | `running` già false; rimuove proprio `beforeUnload`, riabilita solo controlli prima abilitati, aggiorna pulsanti o avvia conferma del conflitto. |

## 9. Percorso sincrono e CLI

```text
Form senza JavaScript
└─ POST admin_image_settings_regenerate_thumbnails (/regenerate-thumbnails)
   └─ ImageSettingsController::regenerateThumbnailsAction()
      └─ form valido → dispatchCommand(Core Command RegenerateThumbnailsCommand)
         └─ RegenerateThumbnailsHandler::handle()

prestashop:thumbnails:regenerate <image> [image-type] [--delete|-d]
└─ PrestaShopBundle\Command\RegenerateThumbnailsCommand::execute()
   └─ CommandBusInterface::handle(Core Command RegenerateThumbnailsCommand)
      └─ stesso RegenerateThumbnailsHandler::handle()
```

| Aspetto | Sincrono / CLI |
|---|---|
| Protezione condivisa | [RegenerateThumbnailsHandler][sync-handler]: `storage?->acquire()` → `storage?->assertAvailable()` → `regenerate()` → rilascio in `finally`. DI del core inietta lo stesso storage; parametro opzionale conserva i chiamanti preesistenti che lo omettono. |
| Chiamate immagini | `deletePreviousImages()`, `regenerateNewImages()`, `regenerateWatermark()`, `regenerateNoPictureImages()` del regenerator; delegano alle primitive condivise della sezione 5. |
| Iterazione prodotti | Metodo preesistente `ProductImageRepository::iterateImagesForThumbnailGeneration()`; non il cursore/checkpoint batch. |
| Differenze | Nessun `ThumbnailRegenerationProcessor`, stato di progresso, liste persistite o AJAX; lock per l'intera esecuzione; controlli storici del tempo nelle operazioni sincrone. |
| Uscita | BO: flash e redirect; CLI: `SymfonyStyle` e codice `Command::SUCCESS`/`FAILURE`. |

## 10. Indice dei componenti

Percorsi relativi alla directory di questo documento. Le righe raggruppate mantengono separati i file con stato N/M/R diverso.

| File | Classe / componente; responsabilità | Chiamanti | Chiamati | Stato |
|---|---|---|---|---|
| [index.html.twig][page], [form-regenerate-thumbnails.html.twig][form-template] | Pagina e form; dati frontend | `ImageSettingsController` | Form view, modale, bundle JS | M |
| [regeneration_progress_modal.html.twig][modal-template] | Modale progresso | Pagina Twig | Popup Bootstrap core | N |
| [index.ts][entry] | Entry point | Bundle pagina | Grid, `initThumbnailRegenerationUI` | M |
| [thumbnail-regeneration-ui.ts][ui] | DOM, conferme, stato visivo | Entry point, eventi | `ThumbnailRegenerator`, `ConfirmModal`, Bootstrap | N |
| [confirm-modal.ts][confirm-modal], [bootstrap_popup.html.twig][popup] | Conferma e struttura popup | UI / template modale | Bootstrap | R |
| [thumbnail-regenerator.ts][transport] | Trasporto sequenziale ed eventi | UI | AJAX, `ImportBatchSizeCalculator` | N |
| [ImportBatchSizeCalculator.ts][calculator] | Adattamento limite | `ThumbnailRegenerator` | Tempo client | R |
| [routing/image_settings.yml][routes] | Rotte immagini, tre nuovi POST | Router Symfony | Controller | M |
| [_design.yml][design-routes] | Prefisso della risorsa rotte | Router Symfony | Rotte immagini | R |
| [ThumbnailRegenerationController.php][controller] | Sicurezza/input, dispatch, JSON/log | Router | Contesti core, form, command bus, logger, traduttore | N |
| [ImageSettingsController.php][image-controller] | Pagina e rigenerazione sincrona | Router | Form, render, bus | M |
| [RegenerateThumbnailsType.php][form-type], [ImageTypeChoiceProvider.php][choice-provider] | Campi/validazione e scelte form | Entrambi i controller | Form core, repository tipi | R |
| [PrestaShopAdminController.php][admin-controller], [AdminSecurityListener.php][admin-security], [AccessDeniedListener.php][access-denied] | Dispatch e sicurezza BO | Controller / kernel | Bus, autorizzazioni, risposte native | R |
| [services/bundle/controller.yml][controller-config], [core/command_bus.yml][bus-config] | Registrazione controller/bus | Container | Risorse controller, bus | R |
| [MessengerCommandBus.php][bus], [CommandAndQueryRegisterPass.php][handler-register] | Dispatch e registrazione handler | Controller / container / CLI | Handler, Messenger | R |
| [StartThumbnailRegenerationCommand.php][start-command], [RegenerateThumbnailsBatchCommand.php][batch-command], [CancelThumbnailRegenerationCommand.php][cancel-command] | Dati CQRS batch | Controller | Handler corrispondenti | N |
| [StartThumbnailRegenerationHandler.php][start-handler], [RegenerateThumbnailsBatchHandler.php][batch-handler], [CancelThumbnailRegenerationHandler.php][cancel-handler] | `handle()` → processore → DTO | Bus | `start()`, `runBatch()`, `cancel()` | N |
| [StartThumbnailRegenerationHandlerInterface.php][start-interface], [RegenerateThumbnailsBatchHandlerInterface.php][batch-interface], [CancelThumbnailRegenerationHandlerInterface.php][cancel-interface] | Contratti handler batch | Implementazioni / bus | DTO di risultato | N |
| [ThumbnailRegenerationState.php][state-dto] | Trasporto risultato | Handler | `toArray()` nel controller | N |
| [ThumbnailRegenerationProcessor.php][processor] | Fasi, unità e transizioni | Handler batch | Storage, regenerator, repository, configurazione | N |
| [ThumbnailRegenerationStorage.php][storage] | Protocollo, stato, liste, lock | Processore, handler sincrono | Pool PSR-6, `LockFactory` / `FlockStore` | N |
| [services/adapter/image.yml][adapter-config], [core/domain/image_settings.yml][handler-config] | DI batch e lock/cache condivisi | Container | Storage, processore, handler | M |
| [ImageThumbnailsRegenerator.php][regenerator] | Primitive ed elaborazione sincrona | Processore, handler sincrono | Path factory, formati, `ImageManager`, `Module`, `Db`, file system | M |
| [ProductImageRepository.php][product-repository] | Bounds/query per ID + iteratore storico | Processore, regenerator | DBAL, DTO immagini | M |
| [ImageTypeRepository.php][type-repository], [LangRepository.php][language-repository] | Tipi e lingue; `LanguageRepositoryInterface` risolta verso `LangRepository` in [bundle/repository.yml][repository-config] | Processore, handler sincrono / regenerator | Doctrine / database | R |
| [ProductImageForThumbnailGeneration.php][product-image-dto] | DTO con ID immagine/prodotto | Repository prodotti | Processore / regenerator | R |
| [ImageDomain.php][domain], [ImageFormatConfiguration.php][formats], [ShopConfigurationInterface.php][configuration] | Domini/directory, formati, configurazione effettiva | Processore / regenerator | Configurazione core | R |
| [ProductImagePathFactory.php][path-factory], [ImageManager.php][image-manager], [Module.php][module], [Db.php][db-legacy], [Hook.php][hook] | Path, codec, moduli, query watermark, hook resize | Regenerator / primitive core | File system / database / moduli | R |
| [RegenerateThumbnailsException.php][exception] | Codici protocollo e ID cancellabile | Storage, processore, controller | Eccezioni dominio | M |
| [Core Command/RegenerateThumbnailsCommand.php][sync-command] | Comando sincrono | BO / CLI | Handler sincrono | R |
| [RegenerateThumbnailsHandler.php][sync-handler] | Rigenerazione completa con lock condiviso | Bus | Storage opzionale, regenerator, repository | M |
| [Bundle Command/RegenerateThumbnailsCommand.php][cli] | Entry point CLI | Console Symfony | Bus, comando sincrono | R |

[page]: ../src/PrestaShopBundle/Resources/views/Admin/Improve/Design/ImageSettings/index.html.twig
[form-template]: ../src/PrestaShopBundle/Resources/views/Admin/Improve/Design/ImageSettings/form-regenerate-thumbnails.html.twig
[modal-template]: ../src/PrestaShopBundle/Resources/views/Admin/Improve/Design/ImageSettings/Blocks/regeneration_progress_modal.html.twig
[entry]: ../admin-dev/themes/new-theme/js/pages/image-settings/index.ts
[ui]: ../admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regeneration-ui.ts
[transport]: ../admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts
[calculator]: ../admin-dev/themes/new-theme/js/pages/import-data/ImportBatchSizeCalculator.ts
[routes]: ../src/PrestaShopBundle/Resources/config/routing/admin/improve/design/image_settings.yml
[design-routes]: ../src/PrestaShopBundle/Resources/config/routing/admin/improve/design/_design.yml
[controller]: ../src/PrestaShopBundle/Controller/Admin/Improve/Design/ThumbnailRegenerationController.php
[image-controller]: ../src/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsController.php
[form-type]: ../src/PrestaShopBundle/Form/Admin/Improve/Design/ImageSettings/RegenerateThumbnailsType.php
[admin-controller]: ../src/PrestaShopBundle/Controller/Admin/PrestaShopAdminController.php
[admin-security]: ../src/PrestaShopBundle/EventListener/Admin/AdminSecurityListener.php
[access-denied]: ../src/PrestaShopBundle/EventListener/Admin/AccessDeniedListener.php
[controller-config]: ../src/PrestaShopBundle/Resources/config/services/bundle/controller.yml
[bus-config]: ../src/PrestaShopBundle/Resources/config/services/core/command_bus.yml
[bus]: ../src/PrestaShopBundle/CommandBus/MessengerCommandBus.php
[handler-register]: ../src/PrestaShopBundle/DependencyInjection/Compiler/CommandAndQueryRegisterPass.php
[start-command]: ../src/Core/Domain/ImageSettings/Command/StartThumbnailRegenerationCommand.php
[batch-command]: ../src/Core/Domain/ImageSettings/Command/RegenerateThumbnailsBatchCommand.php
[cancel-command]: ../src/Core/Domain/ImageSettings/Command/CancelThumbnailRegenerationCommand.php
[start-handler]: ../src/Core/Domain/ImageSettings/CommandHandler/StartThumbnailRegenerationHandler.php
[batch-handler]: ../src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsBatchHandler.php
[cancel-handler]: ../src/Core/Domain/ImageSettings/CommandHandler/CancelThumbnailRegenerationHandler.php
[start-interface]: ../src/Core/Domain/ImageSettings/CommandHandler/StartThumbnailRegenerationHandlerInterface.php
[batch-interface]: ../src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsBatchHandlerInterface.php
[cancel-interface]: ../src/Core/Domain/ImageSettings/CommandHandler/CancelThumbnailRegenerationHandlerInterface.php
[state-dto]: ../src/Core/Domain/ImageSettings/QueryResult/ThumbnailRegenerationState.php
[processor]: ../src/Adapter/Image/ThumbnailRegenerationProcessor.php
[storage]: ../src/Adapter/Image/ThumbnailRegenerationStorage.php
[adapter-config]: ../src/PrestaShopBundle/Resources/config/services/adapter/image.yml
[handler-config]: ../src/PrestaShopBundle/Resources/config/services/core/domain/image_settings.yml
[regenerator]: ../src/Adapter/ImageThumbnailsRegenerator.php
[product-repository]: ../src/Adapter/Product/Image/Repository/ProductImageRepository.php
[type-repository]: ../src/PrestaShopBundle/Entity/Repository/ImageTypeRepository.php
[language-repository]: ../src/PrestaShopBundle/Entity/Repository/LangRepository.php
[repository-config]: ../src/PrestaShopBundle/Resources/config/services/bundle/repository.yml
[product-image-dto]: ../src/Core/Domain/Product/Image/QueryResult/ProductImageForThumbnailGeneration.php
[choice-provider]: ../src/Core/Form/ChoiceProvider/ImageTypeChoiceProvider.php
[confirm-modal]: ../admin-dev/themes/new-theme/js/components/modal/confirm-modal.ts
[popup]: ../src/PrestaShopBundle/Resources/views/Admin/Helpers/bootstrap_popup.html.twig
[domain]: ../src/Core/Domain/ImageSettings/ImageDomain.php
[formats]: ../src/Core/Image/ImageFormatConfiguration.php
[configuration]: ../src/Core/Domain/Configuration/ShopConfigurationInterface.php
[path-factory]: ../src/Adapter/Product/Image/ProductImagePathFactory.php
[image-manager]: ../classes/ImageManager.php
[module]: ../classes/module/Module.php
[db-legacy]: ../classes/db/Db.php
[hook]: ../classes/Hook.php
[exception]: ../src/Core/Domain/ImageSettings/Exception/RegenerateThumbnailsException.php
[sync-command]: ../src/Core/Domain/ImageSettings/Command/RegenerateThumbnailsCommand.php
[sync-handler]: ../src/Core/Domain/ImageSettings/CommandHandler/RegenerateThumbnailsHandler.php
[cli]: ../src/PrestaShopBundle/Command/RegenerateThumbnailsCommand.php
