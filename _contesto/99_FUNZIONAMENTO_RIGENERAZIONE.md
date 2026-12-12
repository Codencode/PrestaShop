# Funzionamento della rigenerazione delle miniature in batch

Riferimento funzionale per la futura descrizione della PR e per i reviewer, ricavato dal sorgente locale e aggiornato il 12 dicembre 2026 per I1–I4 (I3 e I4 aggiungono soltanto copertura automatica, senza cambiare la produzione). Descrive il comportamento implementato, non l'esito di una validazione funzionale. Analisi e piano conservano le decisioni tecniche; checklist, comandi ed esiti sono esclusivamente in [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md).

La mappa tecnica delle chiamate e dei componenti è in [98_FLUSSO_ESECUZIONE.md](98_FLUSSO_ESECUZIONE.md).

## Funzionamento generale

Dal Back Office si scelgono l'entità, i tipi immagine e l'eventuale eliminazione delle miniature precedenti. Dopo la conferma, il server prenota un'esecuzione identificata da un `runId` e associata all'impiegato; l'avvio non elabora immagini. Il browser invia poi richieste AJAX sequenziali, una alla volta: ciascuna elabora un batch di una sola fase e riceve dal server il progresso e la fase successiva.

Le entità supportate sono **categorie, marchi, fornitori, prodotti e negozi**. «Tutte» le esegue in quest'ordine, completando tutte le fasi di un'entità prima di passare alla successiva. Non è prevista elaborazione in background: il browser guida la sequenza. Il form viene disabilitato durante l'operazione e riabilitato al termine; solo il successo completo ne ripristina i valori iniziali.

Al cambio di dominio le liste precedenti vengono rimosse e il progresso torna alla preparazione con cursore, contatore e totale azzerati. La risposta conserva il checkpoint del dominio appena concluso e indica separatamente il dominio e la fase successivi; un duplicato restituisce quel checkpoint senza ripetere gli effetti.

Il percorso sincrono del comando CQRS e della CLI rimane disponibile; il form mantiene il POST sincrono come alternativa senza JavaScript. Le primitive di elaborazione delle immagini sono condivise con il batch.

Le tre azioni AJAX sono esposte da `ThumbnailRegenerationController`; pagina e POST sincrono restano in `ImageSettingsController`. L'estrazione conserva URL, nomi delle rotte, metodi POST, contesto `AdminImages`, autorizzazioni, CSRF, demo, contesti server e contratti JSON.

## Fasi operative e unità di lavoro

Le etichette riportate sono le stringhe inglesi del Back Office, tradotte mediante il sistema nativo di PrestaShop.

| Fase | Etichetta inglese | Significato | Unità conteggiata |
|---|---|---|---|
| Preparazione (`prepare`) | `Preparing images...` | Verifica la directory e prepara gli elenchi del dominio corrente. Per i prodotti acquisisce conteggio e massimo ID immagine; per le altre entità enumera gli originali sul filesystem. Se si elimina, prepara anche l'elenco delle miniature nella directory principale. Non cancella né genera immagini. | Nessun conteggio di immagini elaborate; fase indeterminata. |
| Eliminazione principale (`delete_root`) | `Deleting previous thumbnails...` | Elimina le miniature riconosciute dei tipi selezionati nella directory principale dell'entità, inclusi i placeholder corrispondenti. Riguarda anche i prodotti. | Un file. |
| Eliminazione prodotti (`delete_products`) | `Deleting previous product thumbnails...` | Visita le directory delle immagini prodotto censite nel database ed elimina le miniature corrispondenti ai tipi selezionati. | Un'immagine prodotto, con le miniature pertinenti nella sua directory. |
| Generazione (`generate`) | `Generating thumbnails...` | Genera le destinazioni mancanti da ciascun originale, per tutti i tipi selezionati e i formati configurati. | Un'immagine sorgente, con tutti i tipi e formati applicabili. |
| Filigrana (`watermark`) | `Applying watermarks...` | Solo per i prodotti: invoca i moduli attivi associati ad `actionWatermark`, conservando modalità, ordine e parametri esistenti. L'invocazione richiede che esista l'originale prodotto e che il modulo esponga il metodo previsto. | Un'immagine prodotto, con tutti i moduli previsti. |
| Immagini sostitutive (`placeholders`) | `Generating placeholder images...` | Genera i placeholder mancanti per ogni tipo selezionato e lingua restituita dal repository. La sorgente è l'immagine della lingua, oppure quella della lingua predefinita, oppure `img/noimageavailable.jpg`. | Una coppia tipo immagine/lingua, con tutti i formati configurati. |

## Sequenza per entità

La tabella indica l'ordine completo prima di applicare le condizioni di esclusione descritte sotto.

| Entità e nome BO | Senza eliminazione | Con eliminazione |
|---|---|---|
| Categorie — `Categories` | Preparazione → Generazione → Placeholder | Preparazione → Eliminazione principale → Generazione → Placeholder |
| Marchi — `Brands` | Preparazione → Generazione → Placeholder | Preparazione → Eliminazione principale → Generazione → Placeholder |
| Fornitori — `Suppliers` | Preparazione → Generazione → Placeholder | Preparazione → Eliminazione principale → Generazione → Placeholder |
| Prodotti — `Products` | Preparazione → Generazione → Filigrana → Placeholder | Preparazione → Eliminazione principale → Eliminazione prodotti → Generazione → Filigrana → Placeholder |
| Negozi — `Stores` | Preparazione → Generazione → Placeholder | Preparazione → Eliminazione principale → Generazione → Placeholder |

L'eliminazione è preventiva **per singola entità**: quando è richiesta, le sue fasi di cancellazione devono terminare prima della generazione. Se si seleziona «Tutte», non vengono prima cancellate le miniature di tutte le entità.

### Condizioni di esecuzione ed esclusione

- **Preparazione:** eseguita per ogni entità selezionata; una directory principale assente produce errore. Quando è richiesta una scansione, anche il fallimento della lettura è un errore, non un salto silenzioso.
- **Eliminazione principale:** presente solo con eliminazione attiva e almeno un file riconosciuto nella directory principale. Un file già scomparso è accettato come già eliminato.
- **Eliminazione prodotti:** solo per i prodotti, con eliminazione attiva. Le directory mancanti vengono saltate; non si cercano directory orfane non censite nel database.
- **Generazione:** per le entità non prodotto viene saltata se l'elenco degli originali è vuoto; i nomi riconosciuti comprendono gli originali numerici `.jpg` e le varianti `_thumb.jpg`. I tipi sono quelli applicabili all'entità e all'eventuale selezione specifica.
- **Fasi prodotti basate sul database:** eliminazione prodotti, generazione e filigrana non vengono saltate per il solo conteggio iniziale zero. Si interroga comunque la selezione fino al suo esaurimento. La filigrana resta soggetta alla presenza dei moduli.
- **Filigrana:** esclusa per tutte le altre entità; nei prodotti viene saltata se la lista dei moduli applicabili è vuota. Non viene esclusa soltanto perché non sono state create nuove miniature o perché la lista dei tipi è vuota.
- **Placeholder:** saltati se non esistono coppie tipo/lingua da esaminare. Possono essere generati anche senza originali ordinari dell'entità, grazie alle sorgenti sostitutive.

La presenza di una fase non implica necessariamente scritture: destinazioni già esistenti, tipi assenti o directory prodotto mancanti possono non richiedere alcuna modifica. I contatori misurano il lavoro esaminato, non il numero di file effettivamente creati o eliminati.

## Eliminazione e generazione dei soli mancanti

| Aspetto | Eliminazione attiva | Eliminazione disattivata |
|---|---|---|
| Miniature esistenti | Prima eliminate se riconosciute per i tipi selezionati; poi ricreate nei formati attivi. | Conservate; vengono generate solo le destinazioni assenti. |
| Originali | Conservati. | Conservati. |
| Formati | La cancellazione considera JPG, PNG, WebP e AVIF supportati, anche se non più attivi, e le varianti `2x` riconosciute. | Nessuna pulizia dei formati precedenti. |
| Generazione | JPG e gli ulteriori formati configurati; dimensioni e adattamento derivano dal tipo immagine. | Stesse regole di generazione; nessuna sovrascrittura dei file esistenti. |
| Disponibilità sul Front Office | Le miniature eliminate possono mancare fino alla loro ricreazione. | Le miniature esistenti restano disponibili. |

Anche con eliminazione attiva, la generazione crea soltanto destinazioni assenti: non è una sostituzione progressiva o atomica. Le varianti `2x` riconosciute dalla cancellazione non vengono ricreate automaticamente da questi cicli. La filigrana prodotti conserva il proprio passaggio anche nella modalità «soli mancanti».

## Dimensionamento dei batch e tempo di esecuzione

Ogni nuova coppia entità/fase parte da **una unità**. Il browser misura la durata della richiesta e adatta il limite usando le unità effettivamente elaborate, verso un obiettivo di **5 secondi**, con crescita massima di **quattro volte** le unità del batch precedente e intervallo **1–100**. Il calcolo viene saltato se durata o unità sono zero. Il server impone a sua volta il limite 1–100.

Il server usa inoltre un budget cooperativo di **5 secondi**, misurato con un orologio monotono: se c'è lavoro e non vi sono errori, completa almeno una unità, poi controlla il tempo prima delle successive. Al raggiungimento del budget salva normalmente l'avanzamento; non è un errore.

Una singola immagine può comportare più resize o moduli e superare il budget. La preparazione delle liste non è suddivisa in unità temporizzate. Questi meccanismi riducono la durata tipica delle richieste, ma non garantiscono l'assenza di timeout PHP, web server o proxy.

## Avanzamento visualizzato

La modale `Regenerate thumbnails` mostra entità, etichetta della fase corrente e rapporto **unità elaborate/totale della fase**. La percentuale è `elaborate / totale × 100`, limitata all'intervallo 0–100; non esiste una percentuale complessiva ottenuta sommando fasi con costi diversi.

Prima di ogni apertura per una nuova rigenerazione, entrambe le etichette tornano a `Preparing images...`; barra, contatori, attributi ARIA, messaggi e pulsanti vengono ripristinati. Non vengono mostrate temporaneamente la fase o le informazioni finali dell'esecuzione precedente. Questo reset non viene eseguito durante l'annullamento di un run precedente, che non apre la modale.

All'avvio effettivo di una nuova fase, l'etichetta cambia e la barra diventa indeterminata, senza ereditare i contatori precedenti. Alla risposta vengono mostrati i dati confermati dal server. Preparazione e fasi con totale zero non mostrano una percentuale numerica significativa. Il 100% di una fase non equivale al completamento dell'esecuzione: il messaggio finale positivo compare soltanto con stato server `finished`.

I totali delle liste sono fissati nella preparazione dell'entità; quelli prodotti sono stime del database. La selezione prodotti procede per ID crescente fino al massimo acquisito nella preparazione, senza offset: nuovi ID superiori sono esclusi. La fine deriva dall'esaurimento della selezione, anche se il conteggio iniziale non coincide più; può servire un'ultima richiesta vuota.

## Arresto, concorrenza e refresh

**Avviso prima dell'uscita:** durante un'operazione attiva, dall'avvio fino al termine, il browser può chiedere conferma prima di aggiornare, chiudere o abbandonare la pagina. L'avviso resta attivo anche nell'attesa dopo Stop e durante la richiesta di annullamento del run precedente; viene rimosso dopo successo, annullamento, errore o conflitto concluso, senza rimuovere eventuali gestori di altri componenti BO. Non viene mantenuto durante le sole conferme dopo un tentativo concluso. Scegliendo di restare, l'operazione prosegue; scegliendo di uscire, non viene inviato un annullamento automatico.

Il testo e la lingua della conferma sono controllati dal browser, senza messaggi personalizzabili o nuove traduzioni applicative. Serve un'interazione precedente dell'utente e l'evento non è affidabile in tutte le chiusure, specialmente su mobile. È una precauzione, non un blocco forzato o una garanzia di continuità; i limiti di refresh, stato e prenotazione rimangono invariati. Riferimento: [documentazione MDN di `beforeunload`](https://developer.mozilla.org/en-US/docs/Web/API/Window/beforeunload_event).

**Stop durante la rigenerazione:** il browser attende la risposta del batch corrente, non ne avvia altri e invia cancel. Non interrompe forzatamente PHP e non annulla le modifiche già effettuate. L'esito resta nella modale, con chiusura disponibile al termine; se il batch ha già concluso tutta l'esecuzione, può risultare completata.

**Mutua esclusione:** una sola rigenerazione è autorizzata per installazione, anche tra shop e tra BO e CLI che usano i servizi configurati. Un lock fisico copre l'intera richiesta, compresi gli effetti sulle immagini; una prenotazione logica copre gli intervalli tra richieste. La prenotazione scade dopo **15 minuti di inattività**; la scadenza non revoca un batch che mantiene il lock. Stato e lock risiedono sotto `var/cache/thumbnail_regeneration/`, fuori dalle cache dei singoli ambienti.

**Dopo refresh:** il browser non riprende automaticamente il run precedente. Un nuovo avvio può incontrare la prenotazione. Se il server, sotto lock, identifica un run batch attivo dello stesso impiegato, restituisce `cancellableRunId` nel conflitto e viene proposta una conferma di annullamento. Dopo Stop, la conferma si chiude; il form resta disabilitato durante cancel, il progresso non viene riaperto né aggiornato e l'esito appare tramite notifiche native. Il successo richiede la conferma server per lo stesso run in stato `cancelled`; il form viene riabilitato anche in caso di errore.

Cancel verifica nuovamente run esatto e proprietario sotto lock: una conferma vecchia per A non può annullare un successivo B. Sono esclusi run altrui, rigenerazioni sincrone e CLI. Se il lock è occupato, l'avvio non può identificare il run annullabile; anche cancel può trovare un batch nel frattempo iniziato e fallire con conflitto. Non ci sono attese server, reset forzati o retry automatici. Dopo l'annullamento, un nuovo avvio richiede sempre un'azione manuale.

## Errori e protezioni

- Form e parametri devono essere validi; ogni azione AJAX verifica CSRF, permesso di aggiornamento e restrizione demo. L'impiegato viene ricavato dal server.
- I batch verificano proprietà, contesto shop, configurazioni core rilevanti, tipi e lingue; durante la filigrana viene verificata anche la lista dei moduli. Cambiamenti rilevati impediscono la prosecuzione. Il proprietario può annullare anche dopo un cambio di contesto.
- Gli errori restituiti dalle primitive per una singola immagine durante la generazione consentono di elaborare le immagini successive, anche in altri batch. Il cursore e il contatore avanzano sulle immagini esaminate; nel progresso viene conservato soltanto il primo messaggio, limitato a 1.024 caratteri UTF-8. Alla fine della generazione il run risulta `failed`, senza filigrana, placeholder o domini successivi. Le eccezioni e gli errori di cancellazione, contesto, lock o persistenza interrompono immediatamente; nessun errore viene presentato come successo. I messaggi BO sono traducibili; i dettagli tecnici vengono registrati nei log.
- Richieste duplicate riconosciute restituiscono il risultato memorizzato senza ripetere il lavoro; progressivi non ammessi vengono rifiutati. Un batch segnato iniziato ma non concluso non viene rigiocato automaticamente. Se fallisce il salvataggio finale dopo gli effetti, anche dopo la pulizia delle liste di un batch terminale, il marker precedente resta incerto: una nuova richiesta viene rifiutata, senza ripetere le immagini; i contatori restano quelli confermati prima del batch.
- Su errore HTTP, JSON o rete il client si ferma senza retry. Una risposta persa non conferma né successo né annullamento: la prenotazione può restare attiva. Stato perso/scaduto o liste mancanti non vengono ricostruiti per continuare il vecchio run.
- Non viene effettuato rollback delle immagini già modificate. I risultati terminali e i contatori di un arresto incerto non certificano effetti successivi all'ultimo checkpoint confermato.

## Limiti principali

- Nessun worker, storico durevole, ripresa automatica o avanzamento mantenuto nel browser dopo refresh. Chiudere la pagina lascia terminare l'eventuale richiesta server già partita, ma non guida nuovi batch.
- Dopo una cancellazione interrotta, un nuovo avvio senza eliminazione può lasciare vecchie miniature non ancora eliminate. Un file parziale già esistente può essere saltato: l'esistenza non ne garantisce l'integrità.
- La scansione iniziale e la lettura delle liste possono costare tempo e memoria; un resize o hook può superare il budget. Non è promessa esecuzione esattamente una volta dopo arresti anomali.
- File condivisi fra shop: non si applica un filtro shop alle immagini prodotto. Il controllo della configurazione non congela sorgenti, codice o impostazioni arbitrarie dei moduli; upload e altre modifiche esterne non partecipano automaticamente al lock.
- Cache filesystem e lock locale coordinano il nodo corrente; il funzionamento distribuito richiede entrambi condivisi. Anche le istanze sincrone costruite manualmente senza la guardia restano fuori dalla protezione.
- Nessuna pulizia generale degli orfani, nessuna sostituzione atomica dei file e nessuna garanzia di recupero preciso dopo perdita della cache. I residui temporanei possono restare fino a un successivo avvio autorizzato.

## Riferimenti al sorgente

- Sequenze e condizioni: [`ThumbnailRegenerationProcessor::advance()/processPhase()`](../src/Adapter/Image/ThumbnailRegenerationProcessor.php) e [`ImageDomain`](../src/Core/Domain/ImageSettings/ImageDomain.php).
- Operazioni sulle immagini: [`ImageThumbnailsRegenerator`](../src/Adapter/ImageThumbnailsRegenerator.php), [`ImageFormatConfiguration`](../src/Core/Image/ImageFormatConfiguration.php) e [`ProductImageRepository`](../src/Adapter/Product/Image/Repository/ProductImageRepository.php).
- Etichette e interfaccia: [template della modale](../src/PrestaShopBundle/Resources/views/Admin/Improve/Design/ImageSettings/Blocks/regeneration_progress_modal.html.twig), [pagina immagini](../admin-dev/themes/new-theme/js/pages/image-settings/index.ts), [gestione UI](../admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regeneration-ui.ts), [client batch](../admin-dev/themes/new-theme/js/pages/image-settings/thumbnail-regenerator.ts) e [calcolatore](../admin-dev/themes/new-theme/js/pages/import-data/ImportBatchSizeCalculator.ts).
- Prenotazione, lock e risposte: [`ThumbnailRegenerationStorage`](../src/Adapter/Image/ThumbnailRegenerationStorage.php) e [`ThumbnailRegenerationController`](../src/PrestaShopBundle/Controller/Admin/Improve/Design/ThumbnailRegenerationController.php). Il POST sincrono resta in [`ImageSettingsController`](../src/PrestaShopBundle/Controller/Admin/Improve/Design/ImageSettingsController.php).
