// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### REFACTORING

# Refactoring

Proposte dalla revisione qualitativa dei 32 file sorgente e test del branch
rispetto alla base `61a8cbef88aaecd49b7317a0add100785577ebf5`.
Interventi circoscritti per migliorare manutenibilità e comprensione dei contratti,
preservando comportamento, API pubbliche e protezioni esistenti.

## File da analizzare

- [ ] `admin-dev/themes/new-theme/js/pages/image-settings/index.ts`
  - Confermare l'estrazione proposta: spostare l'inizializzazione del form di
    rigenerazione e la gestione di conferme, progresso, notifiche e `beforeunload`
    in un file locale dedicato, con una sola funzione di inizializzazione.
    Il blocco oggi concentra selettori, stato UI e callback annidati insieme
    all'avvio della grid. Lasciare nell'entry point l'inizializzazione della pagina,
    rimuovendo il blocco trasferito; mantenere `thumbnail-regenerator.ts`
    indipendente dal DOM, senza nuove classi o componenti generici.

- [ ] `admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts`
  - Aggiungere JSDoc breve sul contratto degli eventi di `start()` e `cancel()`:
    `started(true)` identifica il cancel autonomo del run precedente, mentre
    `stopping` e `progress` sono emessi anche da quel flusso; `settled` conclude
    l'operazione anche in caso di errore o conflitto. Chiarire la distinzione tra
    fase confermata da `progress` e fase richiesta da `phaseStarted`.
    Queste informazioni non emergono dalle firme di `EventEmitter` e sono
    essenziali per evitare le regressioni UI già incontrate; non duplicare i tipi
    TypeScript né introdurre nuovi eventi o wrapper.

- [ ] `src/Adapter/Image/ThumbnailRegenerationProcessor.php`
  - Integrare PHPDoc mirati per le strutture `selection` e `progress`, per le
    collezioni di `ImageType` e `LanguageInterface` e per la risposta costruita
    da `result()`: le firme `array` non descrivono questi contratti distinti.
    Aggiungere vicino a `$reportedProgress = $progress`, prima di `advance()`,
    una breve spiegazione del checkpoint concluso rispetto al cursore successivo
    (`domain/phase` e `nextDomain/nextPhase`), soprattutto al cambio di dominio.
    Mantenere l'orchestrazione nella classe attuale: separare ogni fase in una
    classe o in piccoli metodi non offre qui un beneficio proporzionato.

- [ ] `src/Adapter/Image/ThumbnailRegenerationStorage.php`
  - Precisare in PHPDoc la struttura del record restituito da `readState()` e
    degli elenchi restituiti da `loadLists()` (`string[]`), distinguendo i campi
    del protocollo dai payload `selection`, `progress` e `result`, opachi per lo
    storage. Il lettore oggi deve ricostruire il contratto fra creazione,
    validazione e completamento. Chiarire inoltre in `assertAvailable()` che
    l'impiegato opzionale serve soltanto a comunicare il run annullabile al suo
    proprietario durante l'avvio batch; la guardia sincrona omette il parametro.
    Conservare gli attuali commenti su lock, marker incerto e scadenza logica,
    che documentano vincoli non evidenti.

- [ ] `src/Adapter/ImageThumbnailsRegenerator.php`
  - Completare i PHPDoc dei metodi coinvolti con i tipi degli elementi:
    `ImageType[]`, `LanguageInterface[]`, formati `string[]` e righe modulo con
    chiave `name`. In particolare, `$formats` del watermark contiene tipi
    immagine, non estensioni. Precisare i valori sentinella nei ritorni
    (`false` o elenco di errori per `regenerateNewImages()`, `true` o `'timeout'`
    per il watermark), senza modificare firme o nomi dei parametri pubblici.
    Correggere le descrizioni delle primitive che attribuiscono al chiamante
    sincrono il controllo temporale: il controllo è eseguito nella primitiva
    quando abilitato. Sostituire il commento vago `Hook watermark optimization`
    con la sola documentazione utile del contratto.
