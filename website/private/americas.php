<?php
declare(strict_types=1);

// This site is for the languages Indigenous to the Americas and Hawaiʻi.
// A European language is refused by name. Mixed languages that grew here, such as Michif, are welcome.

const AMERICAS_RULE = 'This site is for languages Indigenous to the Americas and Hawaiʻi. Spanish, English, French and other European languages do not belong here. Words that came from Europe belong only where they are part of a creole or mixed language that grew here, such as Michif or Afro-Seminole Creole.';

const EUROPEAN = 'english spanish french portuguese german dutch italian russian danish norwegian bokmal nynorsk swedish icelandic faroese finnish polish ukrainian czech slovak hungarian romanian greek latin irish scottish scots gaelic welsh breton basque euskera catalan galician yiddish croatian serbian slovenian bulgarian lithuanian latvian estonian albanian turkish flemish plautdietsch maltese luxembourgish belarusian macedonian bosnian
    espanol castellano castilian ingles anglais frances francais portugues aleman deutsch nederlands italiano svenska norsk dansk suomi polski russkij';
const AROUND_A_NAME = 'language languages lengua idioma langue lingua the la el le de del of and y e in standard modern old colonial common spoken general american america americano americana americas canadian canada quebec quebecois acadian cajun louisiana mexican mexico mexicano brazilian brazil brasil brasileiro argentine argentinian chilean peruvian colombian cuban puerto rican rico caribbean latin north south central new england british uk us usa united states european europe pennsylvania texas southern northern western eastern low high mennonite';

function plainName(string $name): string
{
    $name = class_exists('Normalizer') ? preg_replace('/\p{Mn}+/u', '', Normalizer::normalize($name, Normalizer::FORM_D) ?: $name) : $name;
    return trim(preg_replace('/[^a-z]+/', ' ', mb_strtolower($name)));
}

/** True for "Spanish" or "Mexican Spanish", but not for "Michif French" or "Afro-Seminole Creole". */
function isEuropean(string $name): bool
{
    $words = array_filter(explode(' ', plainName($name)));
    $european = preg_split('/\s+/', EUROPEAN);
    return array_intersect($words, $european) !== [] && array_diff($words, $european, explode(' ', AROUND_A_NAME)) === [];
}

/** Why a language's name cannot be used, or ''. */
function nameProblem(string $name): string
{
    return isEuropean($name) ? $name . ' is a European language, so it cannot be added. ' . AMERICAS_RULE : '';
}
