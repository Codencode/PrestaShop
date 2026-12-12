// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### REFACTORING

# Refactoring

## Data e stato del documento storico

- **Data della revisione:** 11 dicembre 2026, verificata tramite date autore e committer della cronologia Git del documento (fuso Europe/Rome).
- **Base:** `61a8cbef88aaecd49b7317a0add100785577ebf5`, destinazione `develop`.
- **Commit di riferimento:** `226a7ebac640e20985a6bb710bb081ac15ba5aab` (prima documentazione della revisione, 11 dicembre); `c1a4b3ae88f719fe101aa6e1ebf5673485f37a5d` (prima implementazione); `2d5cfa29dcf72511dfc55e51317345d6547472b3` (ulteriore revisione); `e09420e0503d3d4a921683ccf9650905ff3060a6`, `e4ea6e193bda16ce928230598f5f76fb81ea0274` e `fab052f6d4d2625b55c9ce486865af199b1e6a28` (tre gruppi implementati).
- **Stato della revisione:** conclusa; analisi, decisioni e osservazioni dell'11 dicembre conservate integralmente sotto come storico. Non costituiscono garanzia di correttezza né sostituiscono la [review indipendente del 12 dicembre](06_CODE_REVIEW_2026-12-12.md).
- **Stato dell'implementazione:** i cinque interventi iniziali e i nove successivi qui descritti sono implementati; lo stato aggiornato dei quattro interventi della nuova review è mantenuto nel documento 06, senza alterare lo storico sotto.
- **Stato della validazione:** validazione finale dell’utente del 12 dicembre registrata; restano da chiarire le condizioni applicabili e i limiti nel riferimento operativo unico [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md). Step 7 aperto; step 8 non avviato.
- **Riorganizzazione documentale:** 12 dicembre 2026; rinomina senza rimozione dello storico.

Proposte dalla revisione qualitativa dei 32 file sorgente e test del branch
rispetto alla base `61a8cbef88aaecd49b7317a0add100785577ebf5`.
Interventi circoscritti per migliorare manutenibilità e comprensione dei contratti,
preservando comportamento, API pubbliche e protezioni esistenti.

Tutti e cinque gli interventi sono stati approvati e implementati. Esiti della revisione statica e sole verifiche da ripetere in [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md); step 7 non chiuso e step 8 non avviato.

## Interventi implementati

- [x] `admin-dev/themes/new-theme/js/pages/image-settings/index.ts`
  - Estratte in `thumbnail-regeneration-ui.ts` l'inizializzazione del form di
    rigenerazione e la gestione di conferme, progresso, notifiche e `beforeunload`
    con una sola funzione di inizializzazione, incluso il filtro dei tipi.
    L'entry point inizializza la grid e richiama la funzione; il blocco trasferito
    è rimosso. `thumbnail-regenerator.ts` resta indipendente dal DOM,
    senza nuove classi o componenti generici.

- [x] `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts`
  - Aggiunto JSDoc breve sul contratto degli eventi di `start()` e `cancel()`:
    `started(true)` identifica il cancel autonomo del run precedente, mentre
    `stopping` e `progress` sono emessi anche da quel flusso; `settled` conclude
    l'operazione anche in caso di errore o conflitto. Chiarita la distinzione tra
    fase confermata da `progress` e fase richiesta da `phaseStarted`.
    Queste informazioni non emergono dalle firme di `EventEmitter` e sono
    essenziali per evitare le regressioni UI già incontrate; tipi TypeScript,
    eventi e API conservati, senza wrapper.

- [x] `src/Adapter/Image/ThumbnailRegenerationProcessor.php`
  - Integrati PHPDoc mirati per le strutture `selection` e `progress`, per le
    collezioni di `ImageType` e `LanguageInterface` e per la risposta costruita
    da `result()`: le firme `array` non descrivono questi contratti distinti.
    Aggiunta vicino a `$reportedProgress = $progress`, prima di `advance()`,
    una breve spiegazione del checkpoint concluso rispetto al cursore successivo
    (`domain/phase` e `nextDomain/nextPhase`), soprattutto al cambio di dominio.
    Orchestrazione conservata nella classe attuale, senza separare le fasi.

- [x] `src/Adapter/Image/ThumbnailRegenerationStorage.php`
  - Precisata in PHPDoc la struttura del record restituito da `readState()` e
    degli elenchi restituiti da `loadLists()` (`string[]`), distinguendo i campi
    del protocollo dai payload `selection`, `progress` e `result`, opachi per lo
    storage. Chiarito inoltre in `assertAvailable()` che
    l'impiegato opzionale serve soltanto a comunicare il run annullabile al suo
    proprietario durante l'avvio batch; la guardia sincrona omette il parametro.
    Conservati gli attuali commenti su lock, marker incerto e scadenza logica,
    che documentano vincoli non evidenti.

- [x] `src/Adapter/ImageThumbnailsRegenerator.php`
  - Completati i PHPDoc dei metodi coinvolti con i tipi degli elementi:
    `ImageType[]`, `LanguageInterface[]`, formati `string[]` e righe modulo con
    chiave `name`. In particolare, `$formats` del watermark contiene tipi
    immagine, non estensioni. Precisati i valori sentinella nei ritorni
    (`false` o elenco di errori per `regenerateNewImages()`, `true` o `'timeout'`
    per il watermark), senza modificare firme o nomi dei parametri pubblici.
    Corrette le descrizioni delle primitive che attribuivano al chiamante
    sincrono il controllo temporale: il controllo è eseguito nella primitiva
    quando abilitato. Sostituito il commento vago `Hook watermark optimization`
    con la sola documentazione utile del contratto.

## Nuova revisione qualitativa — interventi approvati

Revisione dell'intera modifica dalla base `61a8cbef88aaecd49b7317a0add100785577ebf5`
all'HEAD `c1a4b3ae88f719fe101aa6e1ebf5673485f37a5d`: 33 file, di cui 26 sorgenti,
configurazioni e template e 7 test. Esaminati UI/trasporto, primitive, processore,
storage, repository, comandi/handler/interfacce, risultato/eccezione, controller,
DI/rotte/Twig e tutti i test della PR, non soltanto l'ultimo commit.
Confrontati anche `ConfirmModal`/`Modal`, i componenti di progresso del core,
il calcolatore CSV e gli helper del controller base.

Le cinque osservazioni sulla UI sono fondate, con due precisazioni: i tre
aggiornamenti della barra hanno semantiche diverse; i selettori delle etichette
sono già concentrati in `showPhase()`, ma vengono risolti a ogni chiamata.
L'estrazione precedente ha separato le responsabilità senza semplificare
duplicazioni e flusso interno. I nove interventi sotto sono approvati e implementati
in sequenza, con un commit per gruppo. Nessun test o build eseguito.

| Gruppo | Stato |
|---|---|
| 1 — Frontend, cinque interventi | Implementato e revisionato staticamente. |
| 2 — Backend, tre interventi | Implementato e revisionato staticamente. |
| 3 — Controller, un intervento | Implementato e revisionato staticamente. |

Verifiche da ripetere soltanto in `04_TEST_E_VERIFICHE.md`. La prima checkbox
include la separazione dell'attesa di chiusura dalla conferma condivisa;
barra e riferimenti DOM hanno un unico punto di aggiornamento. Conservati
API, eventi, modalità di notifica e compatibilità `beforeunload` concordati.
Nel backend `isProductPhase()` classifica le fasi SQL nei due punti di uso;
`failAndThrow(): never` conserva priorità degli errori di persistenza e ordine
cleanup/salvataggio/eccezione, senza promettere atomicità. Le guardie delle
primitive preservano letture, messaggi, timeout e firme pubbliche.
La factory HTTP privata costruisce lo schema comune; l'eventuale ID annullabile
è un argomento opzionale specifico, deciso dal solo catch start/conflitto.
Risultati completi, traduzioni e log conservati. Nessuno scostamento funzionale
intenzionale; validazione runtime pendente, step 7 aperto e step 8 non avviato.

- [x] **Conferme e callback `settled` — `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regeneration-ui.ts`.**
  Le due conferme duplicano creazione, flag `confirmed`, ripristino di `confirming`
  e azione successiva alla chiusura. Condividere questo ciclo in una funzione
  locale che riceva opzioni native di `ConfirmModal` e azione confermata.
  Usare esclusivamente `confirmCallback`/`closeCallback` nell'oggetto opzioni,
  come già nelle due istanze attuali; l'avviso dell'editor non richiede un altro
  componente (vedere l'approfondimento sulle deprecazioni sotto).
  Usarla anche nel ramo del run precedente, lasciando a `settled` ripristino e
  delega con uscita anticipata quando manca il run da annullare. Separare la
  sola attesa di chiusura del progresso dalla costruzione della conferma,
  eliminando la duplicazione anziché distribuire gli stessi blocchi in più file.
  **Beneficio alto; impatto locale; rischio medio:** conservare ID/testi distinti,
  azione solo dopo `hidden.bs.modal`, guardia sulle transizioni `shown`, rimozione
  del solo listener locale e blocco dei doppi invii. Nessun nuovo componente o
  wrapper asincrono generico.

- [x] **Barra e riferimenti DOM — `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regeneration-ui.ts`.**
  Concentrare la scrittura di larghezza, animazione, ARIA e testo, oggi ripetuta
  in `started`, `phaseStarted` e `progress`, in una piccola funzione locale.
  Conservare esplicitamente reset a 0%, attesa indeterminata a 100% e progresso
  confermato con percentuale limitata. Acquisire una volta span della barra e
  due etichette; non memorizzare a inizializzazione gli input abilitati, che
  vanno rilevati per ogni operazione. **Beneficio medio; impatto locale; rischio
  medio:** i tre stati non sono intercambiabili, soprattutto per contatori,
  `aria-valuenow` e totale zero. Nessun beneficio prestazionale misurato rivendicato.

- [x] **Filtro tipi e commenti — `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regeneration-ui.ts`.**
  Nel listener `change`, terminare dopo il ramo `all`, rimuovendo l'`else` e
  l'indentazione del filtro specifico. Eliminare commenti come `First hide`,
  `Reset format selector` e `Else show`, che ripetono le istruzioni.
  **Beneficio contenuto ma concreto; impatto minimo; rischio basso:** mantenere
  reset a tipo 0, visibilità dell'opzione «tutti» e ordine degli aggiornamenti.
  Conservare le spiegazioni di compatibilità `beforeunload` e transizioni Bootstrap.

- [x] **Messaggi delle risposte — `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts`.**
  `request()` ripete controllo array, filtro delle stringhe, concatenazione e
  fallback tecnico per lo stato `failed` e per il payload jqXHR. Condividere
  soltanto questa normalizzazione in un piccolo metodo privato.
  **Beneficio contenuto; impatto interno; rischio basso:** preservare precedenza
  di `errors` su `message`, gestione di valori malformati e fallback localizzato;
  lasciare distinti riconoscimento del conflitto, validazione e ciclo degli eventi.

- [x] **Classificazione delle fasi — `src/Adapter/Image/ThumbnailRegenerationProcessor.php`.**
  `processPhase()` elenca positivamente le fasi SQL dei prodotti, mentre
  `advance()` le riconosce escludendo placeholder e cancellazione principale
  dentro una condizione negata. Condividere il predicato privato per
  `delete_products/generate/watermark` e usarlo per selezione ed esclusione
  delle fasi vuote. Rinominare il locale `$finished` di `runBatch()` in
  `$phaseFinished`, distinguendolo dallo stato terminale del run.
  **Beneficio medio; impatto interno limitato; rischio medio:** le fasi SQL
  devono continuare con totale stimato zero fino all'esaurimento della query;
  watermark senza moduli e checkpoint prima/dopo `advance()` restano invariati.

- [x] **Fallimento persistito ed eccezione — `src/Adapter/Image/ThumbnailRegenerationStorage.php`.**
  I due chiamanti di `fail()` ripetono immediatamente messaggio e codice nel
  `throw` successivo. Fare terminare il metodo privato con l'eccezione dopo il
  salvataggio, rinominandolo `failAndThrow(): never`, rimuovendo le due duplicazioni
  e accorpando il contratto «registra il fallimento e rifiuta la richiesta».
  **Beneficio medio; impatto su un metodo privato e due rami; rischio medio:**
  mantenere cleanup prima del salvataggio e propagazione prioritaria degli
  errori di persistenza, senza alterare marker, scadenza, replay o proprietà.

- [x] **Guardie nelle primitive — `src/Adapter/ImageThumbnailsRegenerator.php`.**
  In `regenerateProductImage()` e `regenerateImageWatermark()` usare ritorni
  anticipati per originale assente/vuoto o assente, rispettivamente: i cicli
  principali perdono un livello di annidamento senza nuovi metodi.
  In `regenerateImage()` eliminare l'alias `$newDir = $dir` e il commento
  `Customizable writing dir`, non corrispondente a una personalizzazione reale.
  **Beneficio medio; impatto circoscritto; rischio medio:** mantenere ordine
  delle letture, controlli per tipo, errori e timeout per modulo anche quando
  il modulo non è invocabile. Non anticipare la verifica della sorgente non
  prodotto prima del controllo delle destinazioni esistenti; firme invariate.

- [x] **Payload degli errori HTTP — `src/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsController.php`.**
  Lo schema senza checkpoint `status/errorCode/errors` viene ricostruito nei
  rami form invalido, demo, CSRF, richiesta invalida ed eccezioni. Condividere
  la sua costruzione in un helper privato che riceva elenco messaggi, codice
  applicativo e stato HTTP; preservare separatamente il risultato completo
  del processore e l'aggiunta condizionale di `cancellableRunId`.
  **Beneficio medio; impatto sul solo controller; rischio basso:** nessun cambio
  di schema/status, log o traduzioni. Le chiamate `trans()` con stringhe
  letterali rimangono nei chiamanti per l'estrazione dei cataloghi; nessun
  nuovo servizio o modifica al controller base.

- [x] **Casi duplicati dei listener — `admin-dev/themes/new-theme/tests/pages/image-settings/thumbnail-regenerator.spec.js`.**
  Il test di errore del listener `started` di start e la tabella dei listener
  di cancel ripetono setup e asserzioni di ripristino. Usare un'unica tabella
  locale con operazione/evento, mantenendo tre casi nominati e le asserzioni
  su zero richieste, errore, `settled` e `isRunning()`.
  **Beneficio contenuto; impatto sul solo test; rischio basso:** nessuna nuova
  fixture generica, nessuna eliminazione di scenari o aspettative.

## Approfondimento sulle deprecazioni

Controllo statico sullo stesso intervallo base/HEAD e su tutti i 33 file della
PR, con verifica delle dichiarazioni richiamate, dei tipi TypeScript locali e
delle dipendenze installate. Nessuna esecuzione dei sorgenti della PR, test o
build. Le nove proposte precedenti sono state successivamente approvate; questo approfondimento
non aggiunge una migrazione di componente.

### `ConfirmModal`: origine e significato dell'avviso

- In `admin-dev/themes/new-theme/js/components/modal/confirm-modal.ts:91–104`
  il JSDoc immediatamente sopra la classe contiene due `@deprecated`: riguardano
  i vecchi argomenti posizionali `confirmCallback` e `cancelCallback` del
  costruttore. Il testo indica le proprietà `confirmCallback` e `closeCallback`
  dell'oggetto opzioni come sostituzione. Il costruttore privilegia già queste
  proprietà e conserva gli argomenti separati per retrocompatibilità.
- La posizione dei tag produce un effetto più ampio nell'editor: la sola
  lettura AST con il parser TypeScript locale 4.9.5 associa entrambi i tag alla
  dichiarazione della classe e `getJSDocDeprecatedTag(ConfirmModal)` li rileva.
  Questo spiega il simbolo barrato anche usando la firma raccomandata; non
  dimostra che sia previsto l'abbandono del componente. Non occorre aggirare
  l'avviso con cast `any`, soppressioni o dipendenze nuove.
- Nessun diverso componente è indicato come sostituto da quel JSDoc o dai
  precedenti locali esaminati. `@components/modal` riesporta la stessa classe,
  anche come default: cambiare percorso d'importazione non è una migrazione.

### Conferme nel core attuale e scelta per questa PR

- `js/components/grid/extension/ajax-bulk-action-extension.ts` sotto il tema
  `admin-dev/themes/new-theme/` usa `new ConfirmModal({... confirmCallback })`:
  è un precedente dell'API a oggetto già usata dalla nostra UI.
  Il core conserva anche usi posizionali, per esempio nella pagina API client
  aggiornata nel 2026: la sola recenza del file non certifica l'uso dell'API
  raccomandata.
- `js/pages/country/components/AddressFormatBuilder.vue`, aggiornato nel maggio
  2026, usa invece `window.confirm()` per il semplice reset dopo la chiusura
  di un dropdown. È una scelta contestuale, non un successore di `ConfirmModal`:
  non conserva pulsanti/testi personalizzati né il ciclo Bootstrap della nostra
  interfaccia. Neppure una modale Vue o un nuovo template di conferma riducono
  qui il lavoro rispetto al componente già disponibile.
- **Decisione approvata:** mantenere `ConfirmModal` e l'API a oggetto nella prima
  checkbox. Condividere il ciclo delle due conferme senza cambiarne il timing:
  `confirmCallback` registra soltanto l'assenso; `closeCallback`, invocato da
  `Modal` su `hidden.bs.modal`, avvia start/cancel soltanto se confermato.
  Per il run precedente attendere prima la chiusura del progresso, conservando
  il recupero su `shown.bs.modal` quando l'apertura è ancora in transizione.
  Mantenere blocco dei doppi invii, ripristino dopo rifiuto/chiusura e nessuna
  riapertura del progresso durante cancel. Sostituire il componente non offre
  un beneficio concreto e aggiunge rischio sulle transizioni.

### Esito del controllo esteso: nuovi utilizzi e codice preesistente

- **Callback posizionali di `ConfirmModal`: preesistenti e rimossi dalla PR.**
  Nella base, `js/pages/image-settings/index.ts` costruiva
  `new (ConfirmModal as any)(opzioni, callback)` e chiamava il vecchio shortcut
  jQuery `$regenerateThumbnailsForm.submit()`. La PR sostituisce entrambi:
  conferma iniziale e nuova conferma del run precedente usano un solo oggetto
  opzioni; il form viene intercettato con `.on('submit', ...)`.
- **`BeforeUnloadEvent.returnValue`: nuovo uso legacy deliberato**, in
  `js/pages/image-settings/thumbnail-regeneration-ui.ts`, nel listener `beforeUnload`. La
  [documentazione MDN](https://developer.mozilla.org/en-US/docs/Web/API/BeforeUnloadEvent/returnValue)
  lo dichiara deprecato, ma ne raccomanda ancora l'impostazione insieme a
  `preventDefault()` per i casi legacy. Il codice segue già questa combinazione
  e ne spiega il motivo. Mantenerla per preservare la compatibilità concordata;
  non proporre la rimozione soltanto per eliminare l'avviso. Nei tipi locali
  `lib.dom.d.ts`, `Event.returnValue` è deprecato, mentre la ridefinizione
  specifica di `BeforeUnloadEvent` non porta il tag: il warning può dipendere
  anche dalla versione dei tipi usata dall'editor.
- **Shortcut jQuery nel componente grid: preesistente, fuori modifica.**
  `js/components/grid/extension/action/row/image_type/delete-image-type-row-action-extension.ts`
  conserva `$form.submit()`, deprecato nei tipi jQuery in favore di
  `.trigger('submit')`. File e collegamento dalla grid erano già presenti nella
  base; non è un nuovo uso introdotto dalla PR e non richiede migrazione qui.
- **`CommonAbstractType`: dipendenza indiretta preesistente.**
  `RegenerateThumbnailsType` e `DeleteImageTypeType` derivano da
  `TranslatorAwareType`, a sua volta derivato da `CommonAbstractType`, deprecato
  dalla 9.0 in favore di `Symfony\Component\Form\AbstractType`. Questi form e
  la gerarchia sono invariati rispetto alla base. La nuova azione start riusa
  il form già presente: migrare la gerarchia condivisa sarebbe fuori scope.
- **PHP e test:** non individuati altri richiami direttamente deprecati nei
  punti aggiunti/modificati, verificando le dichiarazioni core e le API usate
  di DBAL 3.9.3, Cache 6.4.52, Lock 6.4.51 e PHPUnit 10.5.63. Le nuove query
  usano `executeQuery()`/`fetch*()` e selezioni a stringhe separate; i test usano
  `onlyMethods()` e `willReturn*()`, senza le alternative deprecate. Il nome
  `clear()` dello storage indica il pool cache, non il deprecato
  `EntityRepository::clear()`. I warning/deprecation runtime storici non sono
  attribuibili a queste chiamate senza il relativo dettaglio diagnostico.
- **Legacy non equivale a deprecato:** `Db::getInstance()->executeS()`,
  `ImageManager::resize()` e `Module::getInstanceByName()` conservano operazioni
  già presenti nella pipeline sincrona, ora condivise con il batch. Le relative
  dichiarazioni esaminate non sono marcate deprecate. Nessuna sostituzione
  generalizzata con DBAL o dispatcher hook: cambierebbe perimetro e contratti.

I percorsi `js/...` di questa sezione sono relativi a
`admin-dev/themes/new-theme/`; i form sono sotto
`src/PrestaShopBundle/Form/Admin/Improve/Design/ImageSettings/` e i tipi base
sotto `src/PrestaShopBundle/Form/Admin/Type/`. L'esito riguarda le versioni
locali esaminate e il codice richiamato dalla PR, non tutte le API transitive
del core né un certificato di assenza di deprecazioni a runtime.

## Osservazioni scartate e limiti delle proposte

- **Stato UI:** `confirming`, `cancellingPrevious` e run pendente coprono
  rispettivamente conferma/transizione, modalità di notifica e passaggio da
  conflitto a `settled`; `isRunning()` da solo non li sostituisce. Ridurre la
  duplicazione del ciclo di conferma, senza introdurre una macchina a stati
  o sostituire i flag con un oggetto equivalente e più articolato.
- **Componenti core:** `ConfirmModal` resta riutilizzato. Il suo callback di
  conferma precede `hidden`, quindi chiamarvi subito start/cancel cambia il
  comportamento. `Modal::hide()` gestisce le transizioni, ma opera sul proprio
  contenitore e rimuove genericamente i listener `shown`; non sostituisce
  direttamente la logica della modale Twig. `ImportProgressModal` e
  `ProgressModal` richiedono selettori o viste/log/totali propri e non gestiscono
  questa combinazione di reset, fasi e ARIA senza ulteriore adattamento.
- **Backend:** non fondere start/cancel in un esecutore generico, non creare
  classi per ogni fase, né DTO per ogni array. Il ciclo delle richieste, la
  protezione del record e le primitive hanno responsabilità distinte.
  `selection/progress/result`, metadati dei tipi e `typeOrder` non sono copie
  eliminabili: conservano selezione, cursore, replay, contenuto e ordine.
  Le duplicazioni apparenti tra generazione prodotto/non prodotto comprendono
  validazioni e messaggi differenti; il resize è già condiviso.
- **Persistenza e scansioni:** mantenere `try/finally` dei lock e controllo di
  entrambe le liste. Un wrapper di cache/lock nasconderebbe ordine e fallimenti;
  unificare cancel/fail/complete con opzioni moltiplicherebbe le combinazioni.
  Fusione scansioni, cache delle regex e cambio query watermark non dimostrano
  un vantaggio proporzionato e possono cambiare selezione o ordine dei moduli.
- **Test:** fixture filesystem/flock e tabella temporanea verificano contratti
  reali; le sequenze del processore controllano ordine e mancato replay.
  L'attesa di 5,1 secondi verifica il budget senza dipendenze di produzione
  dedicate ai test. Sostituirle con mock, clock o helper trasversali aumenterebbe
  l'infrastruttura o indebolirebbe le asserzioni. I provider HTTP e le altre
  tabelle frontend sono già proporzionati; i messaggi attesi indipendenti dal
  codice di produzione sono intenzionali.
- **API e documentazione:** non rinominare parametri pubblici come `$formats`,
  non unificare sentinelle PHP e non eliminare gli eventi distinti
  `progress/phaseStarted/started(true)`. I PHPDoc delle strutture e i JSDoc
  aggiunti chiariscono contratti non espressi dalle firme; conservarli.
  Nessun intervento autonomo su DTO CQRS, interfacce, repository keyset,
  configurazioni DI, rotte o Twig: non emergono semplificazioni con beneficio
  sufficiente oltre al riutilizzo già presente.
