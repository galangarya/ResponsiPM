<?php

function load_data($file_name) {
    if (!file_exists($file_name)) {
        return false;
    }
    return json_decode(file_get_contents($file_name), true);
}

// 1. Normalisasi cerdas: samakan bahasa gaul & buang kata imbuhan santai
function smart_normalize($text) {
    $text = trim(strtolower($text));
    $text = preg_replace("/[.,?!'\"()\-]+/", " ", $text);

    // Kamus sinonim / bahasa sehari-hari -> kata standar
    $synonyms = [
        "nanya" => "tanya",
        "bertanya" => "tanya",
        "menanya" => "tanya",
        "ngoding" => "coding",
        "koding" => "coding",
        "gimana" => "cara",
        "bagaimana" => "cara",
        "tutorial" => "cara belajar",
        "panduan" => "cara",
        "ajarin" => "cara belajar",
        "ajarkan" => "cara belajar",
        "kasih" => "beri",
        "berikan" => "beri",
        "jelasin" => "jelaskan",
        "pengertian" => "apa itu",
        "definisi" => "apa itu",
        "maksudnya" => "apa itu",
        "tools" => "tool",
        "aplikasi" => "tool",
        "software" => "tool",
        "rekomendasi" => "saran",
        "bagusan" => "lebih bagus",
        "mending" => "lebih bagus",
        "gak" => "tidak",
        "ga" => "tidak",
        "nggak" => "tidak",
        "enggak" => "tidak",
        "yg" => "yang",
        "aja" => "saja",
        "gw" => "aku",
        "gue" => "aku",
        "saya" => "aku",
        "lu" => "kamu",
        "lo" => "kamu",
        "anda" => "kamu",
        "makasih" => "terima kasih",
        "thanks" => "terima kasih",
        "thx" => "terima kasih"
    ];

    // Kata basa-basi yang tidak memengaruhi maksud utama (stopwords)
    $stopwords = [
        "dong", "deh", "sih", "nih", "tuh", "yah", "ya", "yuk", "kok",
        "kalo", "kalau", "misal", "misalnya", "coba", "tolong", "bisa",
        "mau", "ingin", "lagi", "sedang", "itu", "ini", "yang", "dan",
        "di", "ke", "dari", "untuk", "buat", "pada", "dengan", "atau"
    ];

    $words = preg_split("/\s+/", $text, -1, PREG_SPLIT_NO_EMPTY);
    $mapped = [];

    foreach ($words as $w) {
        if (isset($synonyms[$w])) {
            foreach (explode(" ", $synonyms[$w]) as $sw) {
                $mapped[] = $sw;
            }
        } else {
            $mapped[] = $w;
        }
    }

    // Simpan versi tanpa stopwords untuk ekstraksi kata kunci inti
    $coreWords = array_values(array_diff($mapped, $stopwords));

    return [
        "full" => implode(" ", $mapped),
        "core" => !empty($coreWords) ? $coreWords : $mapped
    ];
}

// 2. Hitung skor kecocokan cerdas (gabungan kata kunci inti + kemiripan frase)
function calculate_smart_score($userInput, $entry) {
    $u = smart_normalize($userInput);
    $p = smart_normalize($entry["input"] ?? "");

    if ($u["full"] === "" || $p["full"] === "") {
        return 0;
    }

    // Jika entry di data.json punya daftar "keywords", cek kecocokan kata kuncinya
    $keywordBoost = 0;
    if (!empty($entry["keywords"]) && is_array($entry["keywords"])) {
        foreach ($entry["keywords"] as $kw) {
            $normKw = smart_normalize($kw)["full"];
            if ($normKw !== "" && strpos($u["full"], $normKw) !== false) {
                $keywordBoost = max($keywordBoost, 85); // Langsung tinggi jika kata kunci cocok
            }
        }
    }

    // Hitung irisan kata inti (Overlap / Recall terhadap pola)
    $commonCore = array_intersect($u["core"], $p["core"]);
    $patternCoreCount = count($p["core"]);
    $userCoreCount = count($u["core"]);

    $recallScore = $patternCoreCount > 0 ? (count($commonCore) / $patternCoreCount) * 100 : 0;
    $precisionScore = $userCoreCount > 0 ? (count($commonCore) / $userCoreCount) * 100 : 0;
    $wordF1 = ($recallScore + $precisionScore) > 0
        ? (2 * $recallScore * $precisionScore) / ($recallScore + $precisionScore)
        : 0;

    // Kemiripan karakter
    similar_text(str_replace(" ", "", $u["full"]), str_replace(" ", "", $p["full"]), $charScore);

    $combined = ($wordF1 * 0.65) + ($charScore * 0.35);
    return max($combined, $keywordBoost);
}

// 3. Ambil jawaban terbaik + saran topik jika belum paham
function get_response($input, $qna, $context = "") {
    $bestIdx = 0;
    $bestScore = -1;

    $wordCount = count(preg_split("/\s+/", trim($input), -1, PREG_SPLIT_NO_EMPTY));
    $contextInput = ($wordCount <= 2 && trim($context) !== "")
        ? trim($context) . " " . trim($input)
        : $input;

    for ($i = 0; $i < count($qna); $i++) {
        $score = calculate_smart_score($contextInput, $qna[$i]);

        if ($contextInput !== $input) {
            $directScore = calculate_smart_score($input, $qna[$i]);
            if ($directScore > $score) {
                $score = $directScore;
            }
        }

        if ($score > $bestScore) {
            $bestScore = $score;
            $bestIdx = $i;
        }
    }

    // Jika tetap di bawah 40%, beri jawaban ramah sekaligus rekomendasi pertanyaan yang pasti bisa dijawab
    if ($bestScore < 40) {
        return "Aku belum punya info spesifik soal itu, tapi kamu bisa tanya aku tentang:\n• Apa itu vibe coding & cara memulainya\n• Rekomendasi AI coding tools (Cursor, Copilot, Claude Code)\n• Tips fokus & bikin prompt coding yang bagus!";
    }

    $responses = $qna[$bestIdx]["response"];
    return $responses[random_int(0, count($responses) - 1)];
}