# StatusMapper

Plugin per MantisBT che mostra uno stato esterno agli utenti con livello di accesso basso, mantenendo lo stato interno visibile ai ruoli tecnici.

## Compatibilita

- MantisBT 2.x (richiede almeno 2.0.0)
- PHP compatibile con la tua installazione MantisBT

## Struttura plugin

La cartella del plugin deve chiamarsi esattamente:

- StatusMapper

e contenere almeno:

- StatusMapper.php
- lang/
- pages/

## Installazione locale

1. Copia la cartella StatusMapper dentro la cartella plugins della tua istanza MantisBT.
2. Accedi a Mantis come amministratore.
3. Vai in Manage -> Manage Plugins.
4. Installa StatusMapper.
5. Apri la pagina di configurazione del plugin per creare le mappature stato.

## Configurazione del plugin

Nella pagina di configurazione puoi creare righe di mapping con:

- progetto (specifico o tutti)
- stato interno
- stato esterno
- soglia massima di visibilita (threshold)

Gli utenti con livello minore o uguale alla soglia vedono lo stato esterno.

