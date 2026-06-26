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

## Preparare il pacchetto ZIP per la pubblicazione

Per evitare errori in installazione, lo ZIP deve avere la cartella StatusMapper come radice interna.

Esempio (da una cartella padre del progetto):

```bash
zip -r StatusMapper-1.0.0.zip StatusMapper \
	-x "*/.git/*" "*/.DS_Store"
```

Verifica il contenuto dello ZIP:

```bash
unzip -l StatusMapper-1.0.0.zip | head -n 20
```

Le prime righe devono mostrare percorsi tipo StatusMapper/StatusMapper.php e non file alla radice dello ZIP.

## Pubblicare su GitHub Releases (consigliato)

1. Aggiorna la versione in StatusMapper.php (campo version).
2. Crea un tag Git, per esempio v1.0.0.
3. Crea una Release su GitHub usando quel tag.
4. Allega StatusMapper-1.0.0.zip alla release.

In questo modo gli utenti Mantis possono scaricare una versione stabile e installabile.

## Pubblicazione nel catalogo plugin MantisBT

Se vuoi apparire nel catalogo/community di plugin MantisBT:

1. Prepara una pagina progetto con:
	 - descrizione chiara
	 - versione corrente
	 - requisiti (Mantis/PHP)
	 - istruzioni installazione
	 - link diretto allo ZIP della Release
2. Pubblica l'annuncio nel canale community MantisBT (forum/issue/tracker ufficiale usato dal team).
3. Quando rilasci una nuova versione, aggiorna tag, release e documentazione.

Nota: i canali ufficiali possono cambiare nel tempo; l'approccio piu robusto resta mantenere le release su GitHub con ZIP installabile.

## Configurazione del plugin

Nella pagina di configurazione puoi creare righe di mapping con:

- progetto (specifico o tutti)
- stato interno
- stato esterno
- soglia massima di visibilita (threshold)

Gli utenti con livello minore o uguale alla soglia vedono lo stato esterno.

## Licenza

Se intendi distribuirlo pubblicamente, aggiungi un file LICENSE (es. MIT o GPL) per chiarire i termini d'uso.

