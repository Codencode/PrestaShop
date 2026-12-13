// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### ROADMAP - ALLA FINE ELIMINARE TUTTA LA CARTELLA

# Roadmap

## Obiettivo

Preparare una PR per `develop` che suddivida la rigenerazione delle miniature BO in batch AJAX sequenziali, con avanzamento e interruzione, preservando eliminazione preventiva, CQRS sincrono e CLI.

## Documenti e ripresa del lavoro

Leggere nell'ordine:

1. Questo documento: orientamento e sequenza delle attività.
2. [01_CONTEXT.md](01_CONTEXT.md): requisiti, principi, decisioni e scope.
3. [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md): evidenze del codice, alternative e limiti.
4. [03_IMPLEMENTATION_PLAN.md](03_IMPLEMENTATION_PLAN.md): organizzazione dell'implementazione e contratti.
5. [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md): unica fonte per checklist, comandi, esiti e criteri di chiusura dello step 7.
6. [05_REFACTORING_2026-12-11.md](05_REFACTORING_2026-12-11.md): storico della revisione e degli interventi implementati l'11 dicembre.
7. [06_CODE_REVIEW_2026-12-12.md](06_CODE_REVIEW_2026-12-12.md): review indipendente completa e quattro interventi approvati, con stato di implementazione aggiornato.
8. [07_READABILITY_REVIEW_2026-12-12.md](07_READABILITY_REVIEW_2026-12-12.md): storico dei nove interventi approvati e della successiva separazione visiva dei blocchi logici.
9. [97_PR_DESCRIPTION.md](97_PR_DESCRIPTION.md): raccolta delle informazioni per la descrizione della PR, bozza inglese e questioni da discutere con i maintainer.
10. [98_FLUSSO_ESECUZIONE.md](98_FLUSSO_ESECUZIONE.md): mappa tecnica delle chiamate frontend, HTTP/CQRS, batch, storage e primitive condivise.
11. [99_FUNZIONAMENTO_RIGENERAZIONE.md](99_FUNZIONAMENTO_RIGENERAZIONE.md): riferimento funzionale aggiornato all'implementazione effettiva.

Leggere le istruzioni applicabili del repository e controllare branch, HEAD e working tree prima di riprendere. Root: `D:/cms/Prestashop/_Github/PrestaShop-dev`; branch di sviluppo `improvement/batch-thumbnail-regeneration`. Base sorgente e riferimenti storici negli altri documenti.

## Modalità operativa permanente

Staging e commit sono riservati esclusivamente all'utente. Codex lascia le modifiche nel working tree senza staging, non crea commit e non effettua push, squash, rebase o amend. A ogni consegna propone un titolo di commit in italiano e si ferma per revisione. Test, build e verifiche funzionali solo su esplicita autorizzazione dell'utente. Questa disposizione sostituisce le precedenti autorizzazioni di commit automatici, conservate soltanto come storico quando pertinenti.

## Sequenza della roadmap

| Step | Attività | Riferimento |
|---|---|---|
| 1 | Definire base e progetto minimo | Decisioni approvate in contesto e analisi. |
| 2 | Estrarre primitive e correggere i difetti coinvolti | Implementazione presente. |
| 3 | Introdurre stato temporaneo e mutua esclusione | Implementazione presente. |
| 4 | Implementare selezione, cursori e fasi | Implementazione presente. |
| 5 | Esporre il protocollo HTTP tramite CQRS | Implementazione presente. |
| 6 | Collegare modale e client sequenziale | Implementazione presente, comprese le correzioni successive. |
| 7 | Verificare e chiudere | Stato e condizioni esclusivamente in `04_TEST_E_VERIFICHE.md`. |
| 8 | Rimuovere `_contesto/` | Ultima attività, dopo la chiusura e prima della PR definitiva; trasferire prima le informazioni utili nella descrizione della PR, usando il documento 97 e conservandone una copia esterna. |

## Evoluzione implementativa

Dopo gli step 2–6 sono stati introdotti: distinzione fra fase conclusa e successiva nella UI, riuso della lingua predefinita nei placeholder, conflitto con `cancellableRunId` del solo proprietario, conferma e annullamento del run precedente tramite endpoint esistente, separazione di quel cancel dalla modale di avanzamento, reset completo del progresso e avviso nativo `beforeunload` durante l'operazione.

Restano le decisioni di semplicità: nessun reset del lock, heartbeat, retry, ripresa automatica o persistenza aggiuntiva. Regex lasciate invariate senza beneficio prestazionale misurato; demo sincrono preesistente fuori scope. Limiti tecnici nell'analisi e nel riferimento funzionale.

## Prossimo passo e manutenzione

Il 12 dicembre è stata completata la review indipendente dell'intera PR fino a `fab052f6d4d2625b55c9ce486865af199b1e6a28`. I quattro interventi approvati sono registrati nel documento 06. Dopo la riorganizzazione documentale, l'utente ha autorizzato la loro implementazione sequenziale con quattro commit dedicati, senza test/build/prove funzionali; eccezione limitata descritta nel documento 01. L’implementazione I1–I4 è conclusa fino a `94c6ec3a6f2`; le conclusioni della review restano storiche e i rilievi sono stati affrontati. Per la validazione vale esclusivamente il documento 04, comprese le integrazioni della nuova review. Step 7 aperto; step 8 non avviato.

**Stato corrente dopo la revisione tecnica finale indipendente:** sviluppo, refactoring e revisione tecnica del codice conclusi. Esito e perimetro dell'ultima revisione registrati esclusivamente in [04_TEST_E_VERIFICHE.md](04_TEST_E_VERIFICHE.md), sezione «Revisione tecnica finale indipendente — 12 dicembre 2026». Lo step 7 resta aperto soltanto per le verifiche condizionali applicabili e l'accettazione dei limiti ambientali; nessuna nuova attività generale sul codice prevista. Step 8 non avviato.

L'utente aggiorna la checklist centrale con gli esiti e decide la chiusura dello step 7 secondo i criteri lì indicati; non riaprire automaticamente verifiche già sufficienti. Non duplicare stato, comandi o risultati in questa roadmap o negli altri documenti. Aggiornare decisioni e descrizioni tecniche soltanto quando cambiano.

Non escludere `_contesto/` tramite Git; la sua rimozione resta l'ultima attività dello step 8.
