// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### REFACTORING

# Refactoring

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
