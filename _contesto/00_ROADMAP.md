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

Stato attuale: step 2 e 3 implementati e revisionati staticamente; test creati/aggiornati ma non eseguiti. Validazione funzionale a carico dell'utente; nessun esito runtime dichiarato. Step 2 committato in `bbeb6cb56dd`; step 3 accompagnato dal proprio commit dedicato.

Verifica del 10 dicembre 2026: branch `improvement/batch-thumbnail-regeneration`, HEAD `16f83b81985e2b54c48becfcc6ec82a2c7b125fc`; rispetto al `develop` analizzato cambia soltanto la documentazione. Working tree pulito prima di questo aggiornamento.

Gli step corrispondono alla sequenza di `03_IMPLEMENTATION_PLAN.md`:

Ogni step implementativo (2–6) comprende solo i test realmente necessari, preferibilmente aggiornando quelli esistenti, e la revisione statica di codice e test. Codex fornisce comandi esatti e indicazioni manuali, senza eseguire autonomamente test o verifiche funzionali: l'esecuzione spetta all'utente. Distinguere test creati/aggiornati, da eseguire ed eseguiti con esito verificato. Nessuna copertura fine a sé stessa, suite elaborata o duplicazione.

- [x] **Step 1 — Confermare la base e chiudere il progetto minimo:** analisi, documentazione, principi, dipendenze e approvazione delle soluzioni completati.
- [x] **Step 2 — Estrarre le primitive e correggere i difetti direttamente coinvolti:** implementazione e revisione statica completate; test e verifiche funzionali da eseguire dall'utente.
- [x] **Step 3 — Implementare stato temporaneo e mutua esclusione:** implementazione e revisione statica completate; test e verifiche funzionali da eseguire dall'utente.
- [ ] **Step 4 — Implementare selezione, cursori e fasi:** tutte le operazioni in batch.
- [ ] **Step 5 — Esporre il protocollo HTTP:** endpoint AJAX di avvio, continuazione e annullamento.
- [ ] **Step 6 — Implementare modale e client sequenziale:** avanzamento e interruzione.
- [ ] **Step 7 — Verificare e chiudere:** completare i test necessari, revisione complessiva, istruzioni per verifiche di integrazione/regressione e funzionali/manuali a carico dell'utente, sintesi degli esiti disponibili.
- [ ] **Step 8 — Rimuovere `_contesto/`: ultima attività, dopo le verifiche e prima della preparazione definitiva della PR.**

Richiesta corrente: implementare sequenzialmente step 2 e 3 con commit separati; test e verifiche funzionali solo dell'utente, nessun push. Step 4 facoltativo solo con quota residua determinabile: Codex non può rilevarla e si fermerà dopo lo step 3.

Strategia: test minimi, revisione statica di Codex ed esecuzione manuale dell'utente. Comandi e casi manuali degli step 2 e 3 in `03_IMPLEMENTATION_PLAN.md`.

## Criticità aperte

- Non restano approvazioni progettuali pendenti sulle soluzioni documentate; conservare i limiti e i rischi descritti nell'analisi.
- Restano da misurare durante lo sviluppo costi delle liste e durata delle singole operazioni; nessuna garanzia prestazionale è stata verificata.

Dettagli e limiti sono negli altri documenti: non duplicarli qui.

## Prossimo passo

**Step 4 — Implementare selezione, cursori e fasi**, in una successiva attività dopo la revisione dell'utente. Non avviato: quota residua non determinabile. Prima raccogliere gli esiti delle verifiche degli step 2 e 3; la revisione statica non sostituisce la validazione runtime.

## Manutenzione

Aggiornare questa checklist al completamento di ogni attività, indicando ciò che è in corso e separando implementazione pronta da validazione ancora da eseguire. Aggiornare gli altri documenti quando cambiano evidenze, decisioni, criticità o piano. Non dichiarare superati test o completate verifiche non eseguite. Non escludere `_contesto/` tramite Git.
