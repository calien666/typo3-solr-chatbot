# Design

## Content date

EXT:solr's `created` and `changed` come from `crdate` and `tstamp`/`SYS_LASTCHANGED` and change with every import or
mass update, so they say nothing about the age of the content. The chunk date is read while the chunks are written,
from the row of the page or record in the default language:

- pages: `lastUpdated`, else `SYS_LASTCHANGED`;
- records: the column named in `plugin.tx_solr.index.queue.<name>.chatbot.dateField`; without it, no date.

Integer columns are Unix timestamps, 0 meaning none; `date` and `datetime` columns are parsed as dates, their zero
values meaning none. The date is written as Solr date in UTC into `chunkDate_dateS`, a dynamic field of EXT:solr's
schema, so no configset change is needed.

## Lexical query

```text
q={!edismax qf=$qf mm=$mm boost=$boost v=$question}
```

`mm` and `boost` are only sent when set. The question goes to Solr as it is: the `text` fields of EXT:solr's
configset run the managed stop word and synonym lists of the core at query time, and integrators maintain them in
EXT:solr's backend module for the site search and the chatbot alike. A second stop word list in the extension would
drift from them. The vector query embeds the whole question.

## Boosts

One factor per chunk, the product of:

- the type boost of the chunk's `type`, 1 for types without one;
- the recency factor `(1 - w) + w / (1 + age / halfLife)` with the recency weight `w` (0 to 1) and the age as the
  distance between now and the chunk date in either direction, so upcoming events count as recent. A chunk without a
  date gets `1 - w`.

The lexical query applies it as edismax `boost` function, so that newer chunks enter the lexical top k at all:

```text
product(if(termfreq(type,'tx_news_domain_model_news'),1.5,1),
        sum(0.5,product(0.5,if(exists(chunkDate_dateS),
            recip(div(abs(ms(NOW/HOUR,chunkDate_dateS)),86400000),1,<halfLife>,<halfLife>),0))))
```

`recip(x,1,h,h)` is `h / (x + h)`, which is `1 / (1 + age / h)` with the age in days, written with integers only.
The fusion multiplies the fused score with the same factor, because the vector query has no boost. `RelevanceBoost`
builds both from the same settings.

## Ranks

`ScoredChunk` carries the 1-based rank of the chunk in each list it was found in, keyed by the position of the list
in the fusion: 0 lexical, 1 vector. The command prints them with `-v`; it retrieves once more for this, which is
acceptable for a diagnostic command.

## Today's date

The date of the context's `date` aspect, in the time zone of `solrChatbot.chat.timezone` or the PHP default time zone
when empty. Chunk dates are shown in that time zone, as `Y-m-d`.
