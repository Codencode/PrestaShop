# Preparazione della PR — Rigenerazione delle miniature in batch

**Stato:** documento di lavoro per la futura PR, non descrizione già pubblicata. Fonti: documenti aggiornati al 12 dicembre 2026 contenuti in `_contesto/`. La nota sulla rotta sincrona originale recepisce la successiva richiesta dell'autore. Lo step 7 rimane aperto; nessuna modifica al codice è prevista da questo documento.

## 1. Identificazione della PR

| Campo | Proposta / informazione |
|---|---|
| Titolo inglese | **Regenerate thumbnails in sequential AJAX batches with progress and cancellation** |
| Branch destinazione | `develop` |
| Branch di lavoro | `improvement/batch-thumbnail-regeneration` |
| Tipo | `improvement` |
| Categoria | `BO` (funzionalità principale; interventi anche nel core) |
| BC breaks | `no` come valutazione proposta: contratti e rotta esistenti conservati; dichiarare le differenze intenzionali riportate sotto |
| Deprecations | `no`: nessuna nuova deprecazione introdotta intenzionalmente |
| Issue collegato | Da indicare se disponibile; nessun numero confermato nei documenti esaminati |
| UI Tests | Nessun link a un'esecuzione CI/E2E disponibile; non confondere test Mocha e prove manuali con UI Tests |

Base analizzata: `61a8cbef88aaecd49b7317a0add100785577ebf5`. Ultima revisione tecnica indipendente: `e716c0d82f0a5383e376fa0eafcce7a9a9afbffb`. I riferimenti saranno storici dopo lo squash; non occorre riportarli nella descrizione pubblica. Prima della pubblicazione confermare il template effettivo del repository, il branch e i campi della PR.

## 2. Problema e obiettivo

- La rigenerazione BO attuale elabora le miniature in un'unica richiesta sincrona.
- Con molti originali, tipi immagine, formati o moduli watermark, la richiesta può superare i timeout PHP/HTTP.
- Non è disponibile un avanzamento per fase né un'interruzione controllata.
- La PR distribuisce il lavoro in richieste AJAX sequenziali, sul modello dell'importazione CSV, senza introdurre un sistema generico di job.
- Si intende ridurre il rischio di timeout, non garantire un tempo massimo assoluto per ogni richiesta.

## 3. Funzionalità da presentare

| Funzionalità | Comportamento |
|---|---|
| Selezione | Entità, tipo immagine e opzione di eliminazione preventiva conservati |
| Entità | Categorie, marchi, fornitori, prodotti, negozi; «Tutte» li elabora in quest'ordine |
| Modale | Entità/fase corrente, contatori e barra di avanzamento per fase; preparazione indeterminata |
| Batch | Una richiesta alla volta, un batch di una sola fase; limite adattivo 1–100 unità |
| Stop | Attende il batch corrente, poi richiede cancel; nessun nuovo batch, nessun rollback |
| Abbandono | Avviso nativo del browser durante l'operazione; nessuna cancellazione automatica all'uscita |
| Refresh | Nessuna ripresa automatica; l'impiegato proprietario può annullare il run precedente se il server lo identifica come annullabile |
| Nuovo avvio | Esplicito, mai automatico dopo l'annullamento del run precedente |
| Stato finale | Successo, annullamento o errore; riabilitazione del form e reset della modale al successivo avvio |
| Errori | Messaggi traducibili, dettagli tecnici nei log, nessun retry automatico |

Il progresso misura unità esaminate, non necessariamente file scritti. Il 100% di una fase non equivale al completamento dell'intero run. Non viene calcolata una percentuale globale basata su pesi arbitrari.

### Fasi

```text
prepare
  → delete_root          (se richiesta eliminazione e presenti file pertinenti)
  → delete_products      (solo prodotti, se richiesta eliminazione)
  → generate
  → watermark            (solo prodotti, se presenti moduli applicabili)
  → placeholders
  → dominio successivo / fine
```

Le fasi prive di lavoro possono essere omesse secondo le condizioni implementate; le fasi prodotto basate su query verificano comunque l'esaurimento della selezione, anche con conteggio iniziale zero. L'eliminazione precede la generazione **per ciascun dominio**, non globalmente per tutti i domini. Le destinazioni già esistenti vengono conservate quando non è richiesta eliminazione. Originali, tipi applicabili, formati, fitment, hook e fallback dei placeholder mantengono le regole del core. Le varianti `2x` riconosciute in cancellazione non vengono ricreate automaticamente da questi cicli; il watermark può essere eseguito anche nella modalità soli mancanti.

## 4. Architettura e scelte da motivare

```text
Twig / index.ts
  → thumbnail-regeneration-ui.ts
  → thumbnail-regenerator.ts
  → POST start / batch / cancel
  → ThumbnailRegenerationController
  → Command Bus / comandi CQRS / handler
  → ThumbnailRegenerationProcessor + ThumbnailRegenerationStorage
  → ImageThumbnailsRegenerator / ProductImageRepository / core resize e hook
  → filesystem / database
```

Schema di responsabilità, non stack identico per tutte le azioni: START e CANCEL operano sullo storage senza rigenerare immagini. Per le chiamate effettive vedere `98_FLUSSO_ESECUZIONE.md`.

| Scelta | Motivazione / dettaglio |
|---|---|
| AJAX sequenziale | Il browser orchestra il lavoro; nessuna coda, worker o elaborazione in background |
| Calcolo adattivo | Riutilizzo invariato di `ImportBatchSizeCalculator` del CSV; obiettivo 5 s, limite 1–100, ripartenza da 1 al cambio fase/dominio, crescita massima 4× le unità precedenti |
| Budget server | 5 s cooperativi con orologio monotono; almeno una unità quando c'è lavoro e non vi sono errori, controllo tra unità |
| Unità | Una sorgente con tutti i tipi/formati applicabili; una directory immagine prodotto per cancellazione, un file per cancellazione root, un'immagine prodotto per watermark, una coppia tipo/lingua per placeholder |
| Prodotti | Keyset per `id_image` crescente fino al massimo iniziale; niente offset crescente o manifest completo degli ID |
| Altre entità | Elenchi stabili del dominio corrente sul filesystem; al massimo le liste degli originali e delle cancellazioni root necessarie |
| Stato temporaneo | Cache filesystem dedicata e Symfony Lock; nessuna nuova tabella o dipendenza |
| Controller dedicato | `ThumbnailRegenerationController` separa le tre azioni JSON dal controller della pagina |
| CQRS | Comandi/handler dedicati per avvio, batch e annullamento; il comando sincrono esistente conserva responsabilità e firma |
| Primitive condivise | `ImageThumbnailsRegenerator` evita duplicazione tra percorso sincrono e batch; resize, configurazione dei formati, watermark e placeholder riutilizzano il core |
| Traduzioni | Messaggi tramite sistema nativo PrestaShop; riuso dei componenti BO per conferme, modali e notifiche |

## 5. Sicurezza, concorrenza e consistenza

- Le tre azioni POST verificano autorizzazione `update` nel contesto `AdminImages`, CSRF e modalità demo. START verifica anche il form Symfony.
- Identità dell'impiegato e contesto shop provengono dal server. Run, sequenza e limite sono validati; annullamento riservato al proprietario del run esatto.
- Lock fisico durante ogni richiesta e relativi effetti, prenotazione logica tra richieste. Una sola rigenerazione attiva sul nodo tra BO e CLI che usano i servizi configurati, anche tra shop.
- Stato e lock sotto `var/cache/thumbnail_regeneration/`, separati dalle cache dei singoli ambienti; scadenza logica dopo 15 minuti di inattività. La scadenza non revoca un lock fisico in uso.
- Marker persistito prima degli effetti; checkpoint dopo il batch. Duplicati riconosciuti restituiscono il risultato memorizzato senza ripetere gli effetti; progressivi non ammessi vengono rifiutati.
- Un checkpoint incerto (anche fallimento del salvataggio finale dopo gli effetti) impedisce il replay automatico. Non si promettono semantica exactly-once o ripresa precisa dopo arresto anomalo.
- Controlli del contesto, della configurazione core rilevante, dei tipi e delle lingue prima dei batch; verifica della lista dei moduli durante la fase watermark. Non si congela ogni possibile configurazione esterna.
- L'annullamento del run precedente viene offerto solo quando il server lo riconosce sotto lock come appartenente allo stesso impiegato; non si forza il lock, non si annulla il run di altri e una conferma obsoleta non può annullare un nuovo run.
- Gli errori recuperabili nella generazione non impediscono di elaborare le immagini valide successive, anche in altri batch. Si conserva il primo errore (massimo 1.024 caratteri UTF-8) e si conclude con fallimento prima di watermark, placeholder e domini successivi. Eccezioni e problemi di cancellazione, contesto, lock o persistenza interrompono immediatamente.

## 6. Retrocompatibilità e differenze intenzionali

### Contratti conservati

- Comando CQRS sincrono `RegenerateThumbnailsCommand`, handler, firme pubbliche e comando CLI `prestashop:thumbnails:regenerate`.
- Rotta HTTP sincrona `admin_image_settings_regenerate_thumbnails` (`/regenerate-thumbnails`) e azione `ImageSettingsController::regenerateThumbnailsAction()`.
- Form con action originale come alternativa al percorso JavaScript.
- Invocazione diretta dei moduli `actionWatermark`, ordine e parametri esistenti; resize tramite core e relativo hook.
- Costruzioni precedenti dell'handler sincrono: dipendenza storage opzionale per BC. Le istanze costruite manualmente senza storage non partecipano alla nuova guardia; il percorso DI del core invece la utilizza.

### Differenze intenzionali da dichiarare

- Il percorso BO ordinario diventa asincrono dal punto di vista del browser, ma resta sequenziale e guidato dal client.
- Una rigenerazione concorrente può ora essere rifiutata dal lock/prenotazione condivisi.
- Il POST sincrono rifiuta form non inviati/non validi con errori flash e redirect; le azioni batch restituiscono JSON appropriato.
- Le cancellazioni fallite non sono più ignorate: un file già scomparso è accettato, un reale errore di eliminazione viene segnalato.
- Il batch conserva la semantica di prosecuzione sulle immagini valide dopo errori recuperabili e conclude con errore prima delle fasi successive; mantiene soltanto la prima diagnostica, non una lista illimitata.
- L'asimmetria demo del percorso sincrono è preesistente e resta fuori scope.

### Punto da discutere con i maintainer: rotta HTTP sincrona

La conservazione della rotta originale è una scelta prudenziale, non un requisito imprescindibile della nuova architettura. Non è stato dimostrato che esistano integrazioni esterne che la usino. L'eventuale eliminazione comporterebbe la rinuncia al fallback HTTP senza JavaScript (e richiederebbe di valutarne il form e gli eventuali chiamanti); non richiede invece di eliminare il percorso CQRS sincrono della CLI. Non rimuovere ora la rotta né riaprire lo sviluppo: chiedere il parere dei maintainer.

**Testo inglese da includere nella PR:**

> For now, I have intentionally kept the original synchronous regeneration route (`admin_image_settings_regenerate_thumbnails`) to preserve backward compatibility and minimize the impact on potential existing integrations. It also remains the form's fallback when JavaScript is unavailable. Since the new Back Office flow uses dedicated AJAX endpoints, we could discuss whether the original HTTP route and its fallback should be removed. The CLI uses the synchronous CQRS handler independently of this HTTP route and should remain supported either way.

## 7. Limiti progettuali e scope escluso

| Limite | Conseguenza |
|---|---|
| Budget cooperativo, non timeout rigido | Una sola immagine o hook può superare 5 s; preparazione e deserializzazione delle liste non sono temporizzate per unità |
| Eliminazione preventiva | Miniature temporaneamente mancanti sul FO; nessuna sostituzione atomica o rollback |
| Soli mancanti | Un file parziale già esistente può essere saltato; dopo stop in cancellazione possono restare vecchie miniature |
| Nessun worker o job durevole | Il browser deve guidare i batch; dopo uscita può completarsi la richiesta in corso ma non partono nuovi batch |
| Perdita risposta/stato | Nessun retry o ripresa automatica; prenotazione può restare attiva fino ad annullamento/scadenza; residui temporanei fino a un successivo avvio autorizzato |
| Coordinamento locale | Cache e lock devono essere entrambi condivisi per coordinare più nodi; nessuna promessa di supporto distribuito automatico |
| Multistore | Immagini condivise: nessun filtro shop sugli ID prodotto; il contesto è verificato ma le modifiche esterne, upload e impostazioni arbitrarie dei moduli non sono bloccati universalmente |
| Nessuna pulizia generale | Non si cercano tutti gli orfani o le directory prodotto non censite; non si introduce una nuova politica di pulizia |
| Nessun benchmark esteso | Non dichiarare accelerazioni, riduzioni di memoria misurate o assenza di timeout senza evidenze |

## 8. Evidenze da riportare nella PR

Sintesi da `04_TEST_E_VERIFICHE.md`, che rimane l'unica fonte operativa per comandi, checklist e risultati. Non sommare esecuzioni ripetute e non presentare una review statica come prova runtime.

### Test automatici

| Suite mirate | Test | Asserzioni PHP |
|---|---:|---:|
| `ThumbnailRegenerationProcessorTest` | 10 | 380 |
| `ThumbnailRegenerationStorageTest` | 9 | 69 |
| `ImageSettingsControllerTest` | 1 | 2 |
| `ThumbnailRegenerationControllerTest` | 23 | 92 |
| `ImageThumbnailsRegeneratorTest` | 5 | 16 |
| **PHP** | **48** | **559** |
| `thumbnail-regenerator.spec.js` | 19 | — |
| **Totale sessione completa** | **67** | **559** |

Sessione completa del 12 dicembre 2026, Windows, PHP 8.5.10, PHPUnit 10.5.63. Dopo le correzioni di conformità, rieseguiti con successo 23 test controller (92 asserzioni, 146 ms) e 19 frontend (42 ms): **42 test mirati**, già compresi nelle suite precedenti. Nessun errore/fallimento. Una deprecazione PHPUnit per esecuzione (origine non accertata) e warning Node `MODULE_TYPELESS_PACKAGE_JSON`, non bloccanti. Non dichiarare 109 test distinti, né l'esecuzione della suite completa PrestaShop.

Copertura significativa: transizioni tra tutti i domini, cursori e contatori, errori recuperabili, duplicati e checkpoint incerti, proprietà e protezione dalla sostituzione del run, CSRF/demo delle tre azioni, percorso sincrono, primitive immagini, sequenzialità client, adattamento, stop, conflitti, errori HTTP/rete senza retry.

### Controlli di conformità

| Controllo | Esito da comunicare |
|---|---|
| PHP CS Fixer dry-run | Superato sui 25 PHP interessati |
| PHPStan | Superato sui 25 PHP, configurazione/baseline ufficiali, nessuna nuova soppressione |
| PHP Lint | Superato sui 25 PHP |
| PHPDoc | Verifica statica manuale positiva, anche tramite CS Fixer |
| ESLint | Superato sui 3 TS e test JS (incluso esplicitamente benché normalmente ignorato) |
| Twig CS Fixer | Superato sui 3 template |
| YAML Symfony | Sintassi valida sui 3 YAML; `yamllint` non disponibile |
| Licenze | Confronto testuale mirato positivo sui 32 file applicabili |
| `git diff --check` | Positivo |
| TypeScript `tsc --noEmit` | Non conclusivo: 16 diagnostiche nelle dichiarazioni delle dipendenze, nessuna nei file PR; origine non accertata |
| Symfony `lint:container` | Non conclusivo: errore Monolog, parametro `$maxFiles` string anziché int; origine non accertata |

Controlli PHP finali con PHP 8.1.25; 35 file interessati complessivamente (27 produzione e 8 test), perimetro mirato, non intera CI. YAML e licenze non ripetuti dopo correzioni non pertinenti. Nessun workaround ambientale o nuova configurazione. Tre eccezioni ESLint limitate alle istruzioni interessate: due per gli `await` sequenziali, una per `beforeunload.returnValue` necessario alla compatibilità legacy. Non sono soppressioni globali.

### Verifiche di integrazione e manuali

- Build frontend iniziale e finale confermate dall'autore, senza log completo acquisito.
- Registrazione DI del controller dedicato e quattro rotte verificate tramite `debug:container` e `debug:router`.
- CLI: `php bin/console prestashop:thumbnails:regenerate categories 0`, output di successo; exit code non acquisito.
- BO: conferma complessiva positiva delle prove concordate su prodotti/non prodotti, soli mancanti/eliminazione preventiva, fasi, avanzamento, Stop, reset, refresh, gestione del run precedente, notifiche, errori e avviso di uscita. Nessuna nuova prova BO dichiarata dopo le sole correzioni di conformità.
- Sicurezza HTTP: rifiuto del profilo privo di update confermato; POST start con CSRF del corpo alterato ha restituito HTTP 403, `status: failed`, `errorCode: 3`. Test automatici CSRF/demo su tutte e tre le azioni.
- Revisione tecnica finale indipendente: 27 file di produzione e 3.092 righe di diff esaminate, nessun ulteriore difetto concreto individuato; non è una certificazione runtime o CI.

### Condizioni ancora aperte — da aggiornare prima della pubblicazione

Watermark reale con modulo compatibile; utenti di sistema BO/CLI differenti; multistore reale; lingua BO alternativa; altri listener `beforeunload` presenti; ambiente demo reale; eventuale necessità di pulizia cache. Stabilire applicabilità/esito oppure accettare esplicitamente il limite in `04_TEST_E_VERIFICHE.md`. Non dichiarare queste prove superate sulla base della conferma BO generale. Anche i limiti TypeScript, Monolog e `yamllint` devono essere concordati; non attribuirli con certezza a problemi preesistenti. Nessuna esecuzione E2E/CI remota o stress test esteso attestata.

## 9. Come testare la PR (proposta per i reviewer)

Usare un'installazione di sviluppo con immagini originali e tipi configurati. Compilare gli asset del nuovo tema secondo la procedura del repository. Prima di prove con eliminazione, utilizzare un campione sacrificabile o backup.

1. Aprire **Design → Image Settings → Regenerate thumbnails**. Selezionare un'entità non prodotto e disattivare l'eliminazione. Rimuovere una miniatura del tipo selezionato (non l'originale), avviare e verificare modale, fasi, ricreazione della destinazione assente e conservazione delle altre.
2. Ripetere per prodotti con eliminazione preventiva: controllare che le fasi di eliminazione precedano la generazione, che gli originali siano conservati e che le miniature/placeholder vengano ricreati. Se presente un modulo watermark compatibile, verificare anche la sua fase.
3. Con un campione abbastanza grande, premere Stop: il batch in corso termina, non ne partono altri, il server conferma l'annullamento e il form torna disponibile. Non aspettarsi rollback. Un run già terminato può risultare completato.
4. Avviare nuovamente e verificare il reset della modale. Tentare un refresh mentre il run è attivo: se il browser mostra l'avviso, confermare l'uscita. Dopo il refresh, tentare un nuovo avvio; se il precedente run è ancora riservato e identificabile, verificare la proposta di annullamento per lo stesso proprietario, senza riavvio automatico. Se il lock è occupato, è previsto un conflitto generico: riprovare manualmente dopo il batch.
5. Facoltativo: con BO attivo, provare il comando CLI e verificare il conflitto; dopo fine/annullamento, verificare che la CLI sia nuovamente disponibile. Comando minimo già verificato: `php bin/console prestashop:thumbnails:regenerate categories 0`.
6. Verificare che un impiegato senza permesso update non possa avviare il run e che una richiesta start con token CSRF del corpo alterato sia rifiutata. Le prove estese di sequenza, duplicati e checkpoint sono coperte dai test mirati.

Possibili materiali da aggiungere: breve GIF/video della rigenerazione e Stop, screenshot del progresso, eventuale link UI Tests realmente eseguiti. Non inventare allegati o risultati.

---

## 10. Bozza inglese della descrizione GitHub

Questa sezione è una bozza autonoma da copiare/adattare alla pubblicazione. Il formato segue i campi del template PrestaShop già utilizzati nel progetto; verificare il template corrente in `.github/` prima di inviarla. Le informazioni non confermate non devono essere trasformate in esiti positivi.

**Title:** Regenerate thumbnails in sequential AJAX batches with progress and cancellation

| Questions | Answers |
| --- | --- |
| Branch? | develop |
| Description? | Split Back Office thumbnail regeneration into sequential AJAX batches with adaptive batch sizing, phase-based progress, cooperative cancellation and shared concurrency protection. See details below. |
| Type? | improvement |
| Category? | BO |
| BC breaks? | no — existing synchronous CQRS/CLI contracts and HTTP route retained; intentional behavior changes described below |
| Deprecations? | no |
| How to test? | Follow the steps below. |
| UI Tests | No UI test run link available yet. Targeted automated tests and manual Back Office checks were performed locally. |
| Fixed issue or discussion? | To be completed if applicable. |

### Why this change?

Thumbnail regeneration currently runs in a single synchronous Back Office request. On large catalogs, processing many images, formats and watermark hooks can exceed PHP or HTTP timeouts, with no meaningful progress feedback or controlled way to stop the operation.

This PR splits the work into sequential AJAX requests, following the existing CSV import approach where applicable, while keeping the existing synchronous regeneration pipeline available.

### What has changed?

- A progress modal displays the current image domain, processing phase and confirmed progress, with a Stop action and a browser navigation warning while the operation is active.
- All existing image domains are supported: categories, brands, suppliers, products and stores. The existing image type selection and optional deletion of previous thumbnails are preserved. When all domains are selected, each domain is completed before moving to the next.
- The browser sends one request at a time through dedicated start, batch and cancel endpoints. Batch size is adapted using the existing CSV import batch-size calculator, targeting five seconds per request with limits of 1–100 units. The server also uses a cooperative five-second budget between work units.
- Product images use an ID-based cursor with an initial upper bound; other domains use temporary lists for the current domain. No new database table, background worker or additional dependency is introduced.
- A dedicated controller and CQRS commands/handlers manage the batch workflow. Image operations are shared with the existing synchronous implementation, preserving image formats, fitment, watermark module calls and placeholder behavior.
- The configured Back Office and CLI paths share a lock and a logical reservation. Temporary state is stored in a dedicated filesystem cache, with a 15-minute inactivity expiry.
- Request ownership, context, relevant configuration, sequence and CSRF are checked. Completed duplicate requests can return their recorded result without repeating image operations. An uncertain checkpoint prevents automatic replay.
- Recoverable image generation errors do not prevent subsequent valid images from being processed. The generation phase then fails before later phases, retaining a bounded diagnostic. Invalid synchronous form submissions and failed thumbnail deletions are also handled explicitly.

### Backward compatibility and a question for reviewers

The existing synchronous CQRS command, public contracts and CLI command remain available. The optional storage dependency preserves existing handler constructor calls, while the configured core handler participates in shared concurrency protection. A concurrent regeneration can now be rejected, invalid forms are rejected, and deletion failures are reported rather than silently ignored.

For now, I have intentionally kept the original synchronous regeneration route (`admin_image_settings_regenerate_thumbnails`) to preserve backward compatibility and minimize the impact on potential existing integrations. It also remains the form's fallback when JavaScript is unavailable. Since the new Back Office flow uses dedicated AJAX endpoints, we could discuss whether the original HTTP route and its fallback should be removed. The CLI uses the synchronous CQRS handler independently of this HTTP route and should remain supported either way.

### Scope and limitations

This is a browser-driven workflow, not a background job system. Stop waits for the current batch and does not roll back image changes. After leaving or refreshing the page, the previous operation is not automatically resumed; its owner may explicitly cancel a remaining reservation and then start a new operation.

The time budget is cooperative, not a hard deadline: an individual image, hook or list preparation may exceed it. When deletion is selected, thumbnails can be temporarily unavailable until regenerated. The implementation does not introduce atomic file replacement, automatic retries, exact-once guarantees or a general orphan cleanup mechanism.

The lock coordinates the configured regeneration paths on the local node. Multi-node coordination would require shared state and locks. Image files remain shared across shops; unrelated uploads and external changes are not universally covered by this lock.

### How to test

1. In a development shop, open **Design > Image Settings > Regenerate thumbnails**. Select a non-product image domain and disable deletion of previous images. Remove one generated thumbnail, not its original, then start regeneration. Check progress, recreation of the missing thumbnail and preservation of existing thumbnails.
2. Repeat with product images and deletion enabled. Check that deletion precedes generation, originals are preserved, and applicable thumbnails and placeholders are generated. If a compatible watermark module is installed, check its phase as well.
3. Start a sufficiently long regeneration and click Stop. Check that the current batch finishes, no further batch is sent, and the form is usable again after cancellation is confirmed.
4. Start another regeneration and check that progress is reset. Try refreshing during the operation, then attempt a new start. If the previous reservation is still active and belongs to the same employee, check that it can be explicitly cancelled without automatically starting another regeneration. A currently held lock may instead return a conflict.
5. Verify the existing CLI path with `php bin/console prestashop:thumbnails:regenerate categories 0`. Optionally check mutual exclusion between a running Back Office regeneration and the CLI.
6. Verify that an employee without update permission and a request with an invalid CSRF token cannot start regeneration.

### Local validation

- 48 targeted PHP tests passed (559 assertions) and 19 frontend tests passed. After coding-standard fixes, the affected controller and frontend suites were rerun successfully (23 PHP and 19 frontend tests). These are repeated suites, not additional distinct tests.
- Frontend assets were built successfully. Manual Back Office checks, the existing CLI command, controller/route registration and HTTP permission/CSRF checks were confirmed locally.
- PHP CS Fixer, PHPStan, PHP syntax checks, PHPDoc review, ESLint, Twig CS Fixer, Symfony YAML syntax checks and targeted license-header checks passed for the relevant files. The final PHP compliance checks used PHP 8.1.
- A final static review found no additional concrete defects requiring code changes before maintainer review.

Local validation has limitations: the TypeScript project-wide type check reported dependency declaration errors, Symfony container lint was interrupted by a Monolog type error, and `yamllint` was unavailable. No specific PR-file diagnostic was identified for the TypeScript errors; the origin of these impediments has not been established. PHPUnit and Node emitted non-blocking warnings. Full CI/E2E coverage and large-catalog performance benchmarks are not claimed. Conditional environment-specific checks are not claimed unless separately confirmed.

---

## 11. Checklist prima di pubblicare (solo uso interno)

Questa lista riguarda la preparazione della descrizione, non sostituisce la checklist tecnica del documento 04.

- [ ] Risolvere le condizioni residue e chiudere lo step 7 secondo `04_TEST_E_VERIFICHE.md`.
- [ ] Confermare titolo, categoria, BC/deprecations e template effettivo della PR.
- [ ] Inserire eventuale issue/discussione e link UI Tests solo se disponibili.
- [ ] Aggiornare la sezione inglese con gli esiti condizionali realmente confermati e i limiti esplicitamente accettati.
- [ ] Conservare una copia esterna della documentazione, incluso questo documento.
- [ ] Nello step 8 rimuovere `_contesto/` dalla PR e dalla cronologia finale, secondo la procedura Git autorizzata dall'utente.
- [ ] Verificare il diff finale dopo squash/rebase se effettuati; non includere file temporanei, asset accidentali, token o percorsi locali.
- [ ] Pubblicare la PR solo su esplicita decisione dell'utente; mantenere aperta la discussione sulla rotta originale.

## 12. Fonti interne e aggiornamenti

- [00_ROADMAP.md](00_ROADMAP.md): stato e step 7/8.
- [01_CONTEXT.md](01_CONTEXT.md): motivazioni, scope, principi e decisioni.
- [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md): alternative, limiti e contratti.
- [03_IMPLEMENTATION_PLAN.md](03_IMPLEMENTATION_PLAN.md): organizzazione e componenti.
- [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md): unica fonte degli esiti e delle verifiche aperte.
- [05_REFACTORING_2026-12-11.md](05_REFACTORING_2026-12-11.md), [06_CODE_REVIEW_2026-12-12.md](06_CODE_REVIEW_2026-12-12.md), [07_READABILITY_REVIEW_2026-12-12.md](07_READABILITY_REVIEW_2026-12-12.md): evoluzione qualitativa e correzioni; non serve riportare l'intera cronologia nella PR.
- [98_FLUSSO_ESECUZIONE.md](98_FLUSSO_ESECUZIONE.md): chiamate e responsabilità.
- [99_FUNZIONAMENTO_RIGENERAZIONE.md](99_FUNZIONAMENTO_RIGENERAZIONE.md): comportamento effettivo e limiti.

Aggiornare questo documento quando emerge una decisione da comunicare ai reviewer. Le informazioni ancora aperte sono intenzionalmente distinte dai risultati già acquisiti. Nessuna nuova verifica del sorgente o della CI è stata svolta per redigere questa bozza.
