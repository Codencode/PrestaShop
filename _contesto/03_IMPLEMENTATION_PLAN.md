# Piano di implementazione

**Aggiornamento del 12 dicembre 2026:** questo piano conserva la sequenza storica. I quattro interventi successivi approvati e ora implementati, con stato della validazione aggiornato nel documento 04, sono descritti in [06_CODE_REVIEW_2026-12-12.md](06_CODE_REVIEW_2026-12-12.md), inclusi i vincoli dell'estrazione del controller. La checklist di implementazione resta nel documento 06; quella di validazione resta soltanto nel documento 04. Dopo la riorganizzazione documentale è stata autorizzata e completata l’implementazione sequenziale con quattro commit, secondo l'eccezione nel documento 01; stato di avanzamento nel documento 06. Step 7 aperto e step 8 non avviato.

Questo documento organizza l'implementazione e i contratti. Checklist di validazione, coperture, comandi, esiti e condizioni di chiusura sono mantenuti soltanto in [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md). Funzionamento per PR/reviewer in [99_FUNZIONAMENTO_RIGENERAZIONE.md](99_FUNZIONAMENTO_RIGENERAZIONE.md).

## Modalità operativa permanente

Staging e commit riservati esclusivamente all'utente. Codex lascia le modifiche nel working tree, senza staging/commit, non effettua push, squash, rebase o amend e suggerisce un titolo di commit in italiano. Test, build e verifiche funzionali solo su esplicita autorizzazione. Le autorizzazioni storiche di commit automatici non si applicano alle nuove consegne.

## Base e organizzazione

Piano per `develop`, base sorgente `61a8cbef88aaecd49b7317a0add100785577ebf5`; branch `improvement/batch-thumbnail-regeneration`. Gli step implementativi 2–6 hanno prodotto primitive comuni, storage/lock, processore, protocollo CQRS/HTTP e UI sequenziale. I nomi previsti vanno letti insieme alle implementazioni effettive e alle motivazioni nell'analisi, non come obbligo di aggiungere classi.

Separare primitive condivise, orchestrazione batch e conservazione/protezione dello stato temporaneo. Il comando completo conserva natura sincrona e metodi pubblici realmente attraversati; non diventa un comando che esegue un solo batch. Tre piccoli comandi/handler per start, batch e cancel, con risultato scalare tipizzato unico, rispettano il bus per le scritture richiesto dal contesto controller. Nessun framework generico di job o chiamata tra handler.

Per dominio mantenere cancellazione opzionale completa, generazione, watermark prodotti e placeholder, preceduti da preparazione delle liste senza effetti sulle immagini. Una richiesta elabora una fase alla volta; cursori e passaggi sono autorevoli sul server. Modale e trasporto sono separati dagli eventi già disponibili.

## Evoluzione delle consegne

- **Primitive e guardia:** estrazione delle operazioni elementari; validità del form e cancellazioni fallite gestite; firme complete e CLI conservate. Consolidamento `3bf89c19efd`: formati acquisiti una volta nei metodi completi con parametro opzionale, append degli errori, directory mancanti nel batch, codici terminali/checkpoint, budget monotono cooperativo e dettagli delle primitive preservati.
- **Protocollo HTTP (`b20ed3556d1`):** tre comandi/handler/interfacce e `ThumbnailRegenerationState`, azioni JSON, DI e routing; contesto/impiegato server, CSRF, permessi, demo e messaggi localizzati. Nessuna modifica alla pipeline sincrona.
- **Client (`db0272126c7`) e rifiniture (`eb7c31cdd69`):** client sequenziale senza DOM, `EventEmitter`, conferma e template comune Bootstrap, calcolatore CSV invariato, entry webpack esistente; pagina per rendering e form. Errori per fase senza dettagli server al browser, rimossa la sola classe inerte del pulsante, corretto il caso CSRF che chiamava l'azione sbagliata.
- **Correzioni dopo revisione globale (`6711eb02885`):** `phaseStarted` dopo l'avvio AJAX al cambio dominio/fase e nessun contatore ereditato; lingua predefinita riutilizzata nel batch placeholder. Regex lasciate invariate; demo sincrono fuori scope.
- **Run precedente (`9ac096b4374`, richiesta originaria riferita ad `a8325c2cc108`):** eccezione retrocompatibile con metadato opzionale, `assertAvailable(?int $employeeId = null)`, conflitto start con ID del solo proprietario sotto lock; conferma e cancel esistenti. Separazione UI tramite `cancelling`, notifiche native e nessuna riapertura del progresso o ripartenza automatica.
- **Reset/beforeunload (`567975e7871`):** riuso di `showPhase()` senza dominio per entrambe le etichette; ripristino barra/contatori/ARIA/messaggi/pulsanti prima dell'apertura; handler locale da `started` a `settled`, preservando altri listener. `started` di start nel `try`, come cancel. Nessuna nuova classe, utility o evento.
- **Refactoring approvato:** UI trasferita senza variazioni in `thumbnail-regeneration-ui.ts`, con una sola funzione richiamata dall'entry point dopo la grid. Documentati eventi, strutture degli array, valori sentinella e controlli temporali nei cinque interventi di `05_REFACTORING_2026-12-11.md`; nessuna modifica al protocollo o alla pipeline PHP.

Ogni ulteriore cambiamento richiede una ragione funzionale concreta: applicare KISS, DRY, YAGNI, convenzioni upstream e nessun refactoring accessorio. I limiti dei batch, della persistenza e del browser sono nell'analisi e nel riferimento funzionale.

## Sequenza delle attività

**I2 implementato il 12 dicembre:** endpoint start/batch/cancel e helper HTTP in `ThumbnailRegenerationController.php`; `ImageSettingsController.php` conserva azione sincrona e codice estraneo. Tre soli riferimenti `_controller` aggiornati; discovery e DI già fornite dal resource controller esistente. Requisiti e revisione statica nel documento 06, esecuzioni pendenti nel documento 04.

**Nove semplificazioni approvate — gruppo frontend implementato:** ciclo delle conferme condiviso, callback `settled` ridotta, aggiornamento barra e lookup DOM concentrati, filtro senza `else` e commenti ovvi rimossi; normalizzazione comune dei messaggi e tabella unica dei tre casi di errore dei listener. Ordine degli eventi e transizioni conservato. Autorizzazione limitata ai tre commit in `01_CONTEXT.md`; stato e verifiche in `04_TEST_E_VERIFICHE.md` e `05_REFACTORING_2026-12-11.md`.

**Nove semplificazioni approvate — gruppo backend implementato:** classificazione condivisa delle fasi SQL, nome `phaseFinished`, `failAndThrow(): never` con priorità degli errori di storage, guardie iniziali nelle primitive prodotto/watermark e alias directory rimosso. Firme pubbliche, checkpoint, replay e timeout conservati; nessuna nuova classe o dipendenza.

**Nove semplificazioni approvate — gruppo controller implementato:** factory privata unica degli errori HTTP senza checkpoint. L'ID annullabile opzionale è deciso dal solo catch start/conflitto; nessun nuovo campo, servizio o cambiamento del risultato completo del processore. Revisione statica dei tre gruppi completata; validazione runtime ancora da eseguire, senza chiudere lo step 7 o avviare lo step 8.

### 1. Confermare la base e chiudere il progetto minimo

Decisioni approvate su directory, scadenze, cleanup, deduplicazione, unità/budget, fingerprint, CQRS e guardia sincrona. Base e call site nell'analisi; checklist ed evidenze nel registro centrale.

### 2. Estrarre le primitive e correggere i difetti direttamente coinvolti

- Estrarre dai cicli del rigeneratore le operazioni per sorgente, immagine watermark, placeholder tipo/lingua e file/gruppo di cancellazione.
- Per generazione e filigrana completare tutti i tipi/formati o tutti i moduli dell'immagine prima di avanzare il cursore. Preservare ordine/modalità delle invocazioni e lasciare invariati i controlli temporali del percorso sincrono, compresa la loro collocazione nei cicli esistenti.
- Riutilizzare path factory, `ImageManager::resize()`, formati, fitment e selezione dei file esistenti.
- Mantenere le firme e il percorso effettivo dei metodi pubblici completi; evitare copie dei cicli di resize in un secondo servizio.
- Verificare gli esiti di cancellazione, riutilizzando `ImageNotDeletedException` dove appropriato. Un file già scomparso non deve provocare un errore spurio; un file che rimane non eliminabile deve fermare il processo.
- Gestire nel chiamante il `false` restituito dal metodo di cancellazione esistente.
- Aggiungere `isSubmitted()`/`isValid()` al percorso del form esistente. Preservare scelta iniziale dello switch e semantica dei campi.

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

Non dichiarare supporto multi-nodo sulla base del solo `FlockStore`. Per distribuirlo servono stato e lock entrambi condivisi; predisporre soltanto la possibilità di configurarli senza implementare nuova infrastruttura.

### 4. Implementare selezione, cursori e fasi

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

### 5. Esporre il protocollo HTTP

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

### 6. Implementare modale e client sequenziale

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

### 7. Verificare e chiudere

Seguire esclusivamente le voci necessarie e le condizioni applicabili di [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md). Raccogliere lì esiti ed evidenze, senza duplicare matrici o richiedere nuove esecuzioni prive di motivazione. I principi generali sono in `01_CONTEXT.md`. Non eseguire autonomamente test/build o altre verifiche funzionali.

### 8. Rimuovere la documentazione temporanea

Ultima attività, dopo la chiusura dello step 7 secondo il registro centrale e prima della preparazione definitiva della PR: rimuovere `_contesto/`. Le prove facoltative non diventano prerequisiti della rimozione. Trasferire prima nella sintesi della PR le informazioni necessarie al revisore. Non escludere la directory tramite Git.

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
| Modifica | `src/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsController.php` | Pagina, CRUD, impostazioni e azione sincrona conservati; endpoint AJAX estratti con I2. |
| Modifica | `src/PrestaShopBundle/Resources/config/routing/admin/improve/design/image_settings.yml` | Nuove rotte POST; rotta esistente conservata. |
| Modifica | `src/PrestaShopBundle/Resources/config/services/adapter/image.yml` | Processore, storage, pool e lock; verificare disponibilità nei container necessari. |
| Adeguamento DI previsto | `src/PrestaShopBundle/Resources/config/services/core/domain/image_settings.yml` | Registrare nuovi handler e iniettare esplicitamente la guardia nel gestore completo; autoconfigure già attivo. |
| Eventuale adeguamento DI | `src/PrestaShopBundle/Resources/config/services/adapter/services.yml` | Solo se necessario per l'estrazione del rigeneratore; evitare registrazioni duplicate. |
| Creato allo step 6 | `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts` | Client sequenziale, dimensionamento e arresto, indipendente dal DOM. |
| Estratto nel refactoring approvato | `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regeneration-ui.ts` | Inizializzazione del form, filtro tipi, conferme, rendering, notifiche e `beforeunload`. |
| Modifica | `admin-dev/themes/new-theme/js/pages/image-settings/index.ts` | Inizializzare la grid e richiamare una sola volta l'inizializzazione UI. |
| Creato allo step 6 | `Blocks/regeneration_progress_modal.html.twig` sotto la root viste indicata | Contenuto della modale basato sul template comune. |
| Modifica | `index.html.twig` e `form-regenerate-thumbnails.html.twig` sotto la root viste indicata | Inclusione della modale, URL, testi e dati di collegamento. |

Non prevedere modifiche allo schema database, alla classe CLI, al comando CQRS esistente o al codice CSV. Comandi e gestione degli asset sono nel registro centrale delle verifiche.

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

## Rischi e criteri di accettazione

Il processo deve coprire tutte le fasi senza ripetere operazioni complete a ogni richiesta, rispettare la selezione storica e non generare successo in presenza di errori reali. Duplicati completati non devono ripetere effetti; arresti incerti non devono essere presentati come riprendibili senza rischi.

Restano limiti dichiarati: indisponibilità FO dopo cancellazione, ripresa incompleta se la cancellazione si interrompe, file parziali saltati da `file_exists()`, singola chiamata GD/hook costosa, memoria delle liste, modifiche concorrenti esterne e infrastruttura multi-nodo non automaticamente coordinata. Non risolverli ampliando silenziosamente lo scope: registrare evidenze e concordare eventuali interventi successivi.
