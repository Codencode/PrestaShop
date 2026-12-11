// TODO <cnc> ##### RIGENERAZIONE IMMAGINI BATCH ##### ROADMAP - DA ELIMINARE

# Roadmap

## Obiettivo

Preparare una PR per `develop` che suddivida la rigenerazione delle miniature BO in batch AJAX sequenziali, con avanzamento e interruzione, preservando eliminazione preventiva, CQRS sincrono e CLI.

## Ripresa in una nuova chat

Prima di sviluppare, leggere **tutti** i documenti nell'ordine numerico:

1. Questo documento: stato e prossimo passo.
2. [01_CONTEXT.md](01_CONTEXT.md): requisiti, decisioni e scope.
3. [02_TECHNICAL_ANALYSIS.md](02_TECHNICAL_ANALYSIS.md): evidenze del codice, alternative e limiti.
4. [03_IMPLEMENTATION_PLAN.md](03_IMPLEMENTATION_PLAN.md): attività, file e verifiche.

Leggere anche le istruzioni applicabili del repository. Verificare branch, commit e working tree prima di usare le analisi come riferimento.

## Stato e checklist

Stato attuale: step 2–4 implementati, revisionati e consolidati staticamente; test creati/aggiornati ma non eseguiti. Validazione a carico dell'utente; nessun esito runtime dichiarato. Commit: step 2 `bbeb6cb56dd`, step 3 `4a979b9baed`, step 4 `2cb42e4b1b5`; consolidamento accompagnato da un unico commit dedicato.

Verifica iniziale del consolidamento: branch `improvement/batch-thumbnail-regeneration`, HEAD `2cb42e4b1b5`, working tree pulito. Base sorgente `develop` e analisi storica indicate negli altri documenti.

Gli step corrispondono alla sequenza di `03_IMPLEMENTATION_PLAN.md`:

Ogni step implementativo (2–6) comprende solo i test realmente necessari, preferibilmente aggiornando quelli esistenti, e la revisione statica di codice e test. Codex fornisce comandi esatti e indicazioni manuali, senza eseguire autonomamente test o verifiche funzionali: l'esecuzione spetta all'utente. Distinguere test creati/aggiornati, da eseguire ed eseguiti con esito verificato. Nessuna copertura fine a sé stessa, suite elaborata o duplicazione.

- [x] **Step 1 — Confermare la base e chiudere il progetto minimo:** analisi, documentazione, principi, dipendenze e approvazione delle soluzioni completati.
- [x] **Step 2 — Estrarre le primitive e correggere i difetti direttamente coinvolti:** implementazione e revisione statica completate; test e verifiche funzionali da eseguire dall'utente.
- [x] **Step 3 — Implementare stato temporaneo e mutua esclusione:** implementazione e revisione statica completate; test e verifiche funzionali da eseguire dall'utente.
- [x] **Step 4 — Implementare selezione, cursori e fasi:** implementazione e revisione statica completate; test creati, da eseguire dall'utente.
- [ ] **Step 5 — Esporre il protocollo HTTP:** endpoint AJAX di avvio, continuazione e annullamento.
- [ ] **Step 6 — Implementare modale e client sequenziale:** avanzamento e interruzione.
- [ ] **Step 7 — Verificare e chiudere:** completare i test necessari, revisione complessiva, istruzioni per verifiche di integrazione/regressione e funzionali/manuali a carico dell'utente, sintesi degli esiti disponibili.
- [ ] **Step 8 — Rimuovere `_contesto/`: ultima attività, dopo le verifiche e prima della preparazione definitiva della PR.**

Richiesta corrente: revisione degli otto punti e consolidamento degli step 2–4, con budget server cooperativo semplificato, test minimi non eseguiti e unico commit dedicato. Sequenza degli otto step invariata; step 5 e successivi non autorizzati. Nessun push.

Strategia: test minimi, revisione statica di Codex ed esecuzione manuale dell'utente. Comandi aggiornati e casi manuali nella consegna del consolidamento in `03_IMPLEMENTATION_PLAN.md`.

## Criticità aperte

- Non restano approvazioni progettuali pendenti sulle soluzioni documentate; conservare i limiti e i rischi descritti nell'analisi.
- Restano da misurare durante lo sviluppo costi delle liste e durata delle singole operazioni; nessuna garanzia prestazionale è stata verificata.

Dettagli e limiti sono negli altri documenti: non duplicarli qui.

## Prossimo passo

**Step 5 — Esporre il protocollo HTTP: endpoint AJAX di avvio, continuazione e annullamento**, dopo la revisione dell'utente e una nuova autorizzazione. Raccogliere gli esiti dei test degli step 2–4; la revisione statica non sostituisce la validazione runtime.

## Manutenzione

Aggiornare questa checklist al completamento di ogni attività, indicando ciò che è in corso e separando implementazione pronta da validazione ancora da eseguire. Aggiornare gli altri documenti quando cambiano evidenze, decisioni, criticità o piano. Non dichiarare superati test o completate verifiche non eseguite. Non escludere `_contesto/` tramite Git.
