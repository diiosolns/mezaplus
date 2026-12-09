# Mwongozo mfupi wa MezaPlus kwa wasimamizi wa jukwaa

> **Inasubiri ukaguzi wa mzungumzaji asilia wa Kiswahili.** Maandishi haya yameandaliwa na timu ya uundaji (ADR-0022
> §7). Toleo la Kiingereza: [platform-quick-guide.en.md](platform-quick-guide.en.md).

Kwa timu ya MezaPlus (mmiliki wa jukwaa, wasimamizi, msaada) wakati wa majaribio. Maelezo zaidi:
[admin-guide.md](admin-guide.md) na [docs/operations](../operations/) (kwa Kiingereza).

## Kila unapoingia
- **Kuingia kwa hatua mbili** ni lazima kwa akaunti za jukwaa. Mara ya kwanza utapelekwa **Usalama**: changanua msimbo
  wa QR kwa programu ya uthibitishaji, andika msimbo, bonyeza **Washa**, na hifadhi misimbo ya dharura 10 nje ya mtandao.
- Tumia **Usimamizi wa jukwaa** kutoka menyu ya akaunti. Majukumu ya jukwaa hayatoi ruhusa kwenye eneo la kazi la mgahawa.

## Kila siku (dakika 10, mmiliki au msimamizi aliyeteuliwa)
1. **Afya**: hakuna kazi iliyochelewa (*Overdue*), hakuna kazi iliyoshindwa, nakala rudufu (backup) ya usiku wa jana
   ipo, makosa ya saa 24 yameelezwa.
2. **Migahawa**: idhinisha migahawa mipya ya majaribio (ile 3–5 iliyokubaliwa tu); hakikisha hakuna iliyosimamishwa bila sababu.
3. **Msaada**: jibu tiketi zilizo wazi siku hiyo hiyo ya kazi. Kufungua tiketi kunaandikwa kwenye kumbukumbu ya ukaguzi ya mgahawa huo.
4. **Usajili → Malipo**: thibitisha au kataa taarifa za malipo (malipo ya majaribio yanaandikwa kwa mkono; hakuna lango la malipo).

## Kila wiki
- Jumatatu: ukaguzi wa kurejesha nakala wa Jumapili umefaulu (**Afya → Kazi zilizopangwa → backups:verify**).
- **Kumbukumbu ya ukaguzi**: pitia vitendo vya jukwaa (majukumu yaliyotolewa, kuweka upya, kurudia kazi zilizoshindwa).
- `php artisan loyalty:reconcile` kupitia SSH: lazima itoe 0.

## Kila mwezi
- Pakua folda mpya zaidi ya nakala rudufu kwenye hifadhi iliyosimbwa ya mmiliki; iandike kwenye daftari la uendeshaji.
- Kagua nani ana majukumu ya jukwaa (**Watumiaji**); waondoe walioondoka.

## Kazi za kawaida
| Kazi | Wapi |
|---|---|
| Mtumiaji amepoteza simu | **Watumiaji → (mtumiaji) → Weka upya kuingia kwa hatua mbili** baada ya kuthibitisha utambulisho kwa simu au ana kwa ana; sababu ni lazima |
| Kusimamisha mtumiaji au mgahawa | **Watumiaji → (mtumiaji)** / **Migahawa → (mgahawa)**, pamoja na sababu |
| Kuwaambia migahawa yote jambo | **Matangazo → tangazo jipya → Chapisha** |
| Kubadilisha bei au vipengele vya mpango | **Mipango** (bei ni mapendekezo hadi mmiliki athibitishe) |
| Kubadilisha simu/barua pepe ya umma | **Mipangilio** |
| Kazi imeshindwa | **Afya → Kazi zilizoshindwa**: soma, rekebisha chanzo, kisha rudia au futa (inaandikwa kwenye ukaguzi) |

## Kamwe usifanye
- Usiingie kwa nenosiri la mtumiaji wa mgahawa, usiliombe, wala usishiriki lako.
- Usiendeshe `migrate:fresh`, `migrate:reset`, `db:wipe` au `key:generate` kwenye seva halisi.
- Usitume taarifa za wateja kwa barua pepe au ujumbe; tumia uhamishaji (export) wa mgahawa wenyewe.
- Hakuna malipo halisi wala mtoa huduma wa SMS hadi mmiliki aidhinishe (docs/pilot/blockers.md).

Matukio ya dharura: [incident-response.md](../operations/incident-response.md).
