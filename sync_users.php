<?php

/**
 * ユーザーリスト同期処理
 * 現状のTSVと同期対象CSVを比較し、差分ファイルを出力する
 */

// ファイルパスの設定
$currentUserListPath = 'userlist.tsv';
$syncUserListPath = 'userlist.csv';

// 出力ファイルパスの設定
$deleteUserShellPath = 'deluser.sh';
$updateUserByLoginPath = 'updateuser_by_user_login.csv';
$updateUserByEmailPath = 'updateuser_by_user_email.csv';
$updateUserUnknownPath = 'updateuser_unknown.csv';
$newUserByLoginPath = 'newuser_by_user_login.csv';
$newUserByEmailPath = 'newuser_by_user_email.csv';
$newUserUnknownPath = 'newuser_unknown.csv';

/**
 * TSVファイルを読み込む
 */
function readTSV($filepath) {
    $data = [];
    if (!file_exists($filepath)) {
        die("ファイルが見つかりません: $filepath\n");
    }
    
    $file = fopen($filepath, 'r');
    if ($file === false) {
        die("ファイルを開けません: $filepath\n");
    }
    
    // ヘッダー行を読み込む
    $headers = fgetcsv($file, 0, "\t");
    
    while (($row = fgetcsv($file, 0, "\t")) !== false) {
        if (count($row) === count($headers)) {
            $data[] = array_combine($headers, $row);
        }
    }
    
    fclose($file);
    return $data;
}

/**
 * CSVファイルを読み込む
 */
function readCSV($filepath) {
    $data = [];
    if (!file_exists($filepath)) {
        die("ファイルが見つかりません: $filepath\n");
    }
    
    $file = fopen($filepath, 'r');
    if ($file === false) {
        die("ファイルを開けません: $filepath\n");
    }
    
    // ヘッダー行を読み込む
    $headers = fgetcsv($file);
    
    while (($row = fgetcsv($file)) !== false) {
        if (count($row) === count($headers)) {
            $data[] = array_combine($headers, $row);
        }
    }
    
    fclose($file);
    return $data;
}

/**
 * CSVファイルに書き込む
 */
function writeCSV($filepath, $data, $headers) {
    $file = fopen($filepath, 'w');
    if ($file === false) {
        die("ファイルを開けません: $filepath\n");
    }
    
    // ヘッダーを書き込む
    fputcsv($file, $headers);
    
    // データを書き込む
    foreach ($data as $row) {
        $rowData = [];
        foreach ($headers as $header) {
            $rowData[] = isset($row[$header]) ? $row[$header] : '';
        }
        fputcsv($file, $rowData);
    }
    
    fclose($file);
}

// ①現状のuserlist.tsvを読み込む
echo "現状のuserlist.tsvを読み込んでいます...\n";
$currentUsers = readTSV($currentUserListPath);
echo "読み込み完了: " . count($currentUsers) . "件\n";

// ②同期対象userlist.csvを読み込む
echo "同期対象userlist.csvを読み込んでいます...\n";
$syncUsers = readCSV($syncUserListPath);
echo "読み込み完了: " . count($syncUsers) . "件\n";

// インデックスを作成
$currentByEmail = [];
$currentByLogin = [];
foreach ($currentUsers as $user) {
    $currentByEmail[$user['user_email']] = $user;
    $currentByLogin[$user['user_login']] = $user;
}

$syncByEmail = [];
$syncByLogin = [];
foreach ($syncUsers as $user) {
    $syncByEmail[$user['user_email']] = $user;
    $syncByLogin[$user['user_login']] = $user;
}

// 1. deluser.sh を生成
echo "\ndeluser.shを生成しています...\n";
$deleteEmails = [];
foreach ($currentByEmail as $email => $user) {
    if (!isset($syncByEmail[$email])) {
        $deleteEmails[] = $email;
    }
}

$shellScript = "#!/bin/bash\n\n";
$shellScript .= "# 削除対象ユーザー数: " . count($deleteEmails) . "\n\n";
foreach ($deleteEmails as $email) {
    $shellScript .= "sudo -u www-data php8.3 ./wp-cli.phar user delete {$email} --yes --skip-themes --skip-plugins=setting-publish-post\n";
}

file_put_contents($deleteUserShellPath, $shellScript);
chmod($deleteUserShellPath, 0755);
echo "削除対象ユーザー: " . count($deleteEmails) . "件\n";

// 2. updateuser_by_user_login.csv を生成
echo "\nupdateuser_by_user_login.csvを生成しています...\n";
$updateByLogin = [];
foreach ($syncUsers as $syncUser) {
    $login = $syncUser['user_login'];
    
    // ①②ともにuser_loginが存在するか確認
    if (isset($currentByLogin[$login])) {
        $currentUser = $currentByLogin[$login];
        
        // user_login以外のカラムが変更されたか確認
        $isChanged = false;
        
        // display_nameの比較
        if (isset($syncUser['display_name']) && isset($currentUser['display_name'])) {
            if ($syncUser['display_name'] !== $currentUser['display_name']) {
                $isChanged = true;
            }
        }
        
        // user_emailの比較
        if (isset($syncUser['user_email']) && isset($currentUser['user_email'])) {
            if ($syncUser['user_email'] !== $currentUser['user_email']) {
                $isChanged = true;
            }
        }
        
        // roleの比較
        $syncRole = isset($syncUser['role']) ? $syncUser['role'] : '';
        $currentRole = isset($currentUser['roles']) ? $currentUser['roles'] : '';
        if ($syncRole !== $currentRole) {
            $isChanged = true;
        }
        
        if ($isChanged) {
            $updateByLogin[] = $syncUser;
        }
    }
}

$csvHeaders = ['user_login', 'user_email', 'first_name', 'display_name', 'role'];
writeCSV($updateUserByLoginPath, $updateByLogin, $csvHeaders);
echo "user_loginで更新対象: " . count($updateByLogin) . "件\n";

// 3. updateuser_by_user_email.csv を生成
echo "\nupdateuser_by_user_email.csvを生成しています...\n";
$updateByEmail = [];
foreach ($syncUsers as $syncUser) {
    $email = $syncUser['user_email'];
    
    // ①②ともにuser_emailが存在するか確認
    if (isset($currentByEmail[$email])) {
        $currentUser = $currentByEmail[$email];
        
        // user_email以外のカラムが変更されたか確認
        $isChanged = false;
        
        // user_loginの比較
        if (isset($syncUser['user_login']) && isset($currentUser['user_login'])) {
            if ($syncUser['user_login'] !== $currentUser['user_login']) {
                $isChanged = true;
            }
        }
        
        // display_nameの比較
        if (isset($syncUser['display_name']) && isset($currentUser['display_name'])) {
            if ($syncUser['display_name'] !== $currentUser['display_name']) {
                $isChanged = true;
            }
        }
        
        // roleの比較
        $syncRole = isset($syncUser['role']) ? $syncUser['role'] : '';
        $currentRole = isset($currentUser['roles']) ? $currentUser['roles'] : '';
        if ($syncRole !== $currentRole) {
            $isChanged = true;
        }
        
        if ($isChanged) {
            $updateByEmail[] = $syncUser;
        }
    }
}

writeCSV($updateUserByEmailPath, $updateByEmail, $csvHeaders);
echo "user_emailで更新対象: " . count($updateByEmail) . "件\n";

// 4. updateuser_unknown.csv を生成（被った行のみ）
echo "\nupdateuser_unknown.csvを生成しています...\n";
$updateUnknown = [];
$updateByLoginEmails = array_column($updateByLogin, 'user_email');
$updateByEmailEmails = array_column($updateByEmail, 'user_email');

foreach ($updateByEmail as $user) {
    if (in_array($user['user_email'], $updateByLoginEmails)) {
        $updateUnknown[] = $user;
    }
}

writeCSV($updateUserUnknownPath, $updateUnknown, $csvHeaders);
echo "両方で更新対象（重複）: " . count($updateUnknown) . "件\n";

// 5. newuser_by_user_login.csv を生成
echo "\nnewuser_by_user_login.csvを生成しています...\n";
$newUserByLogin = [];
foreach ($syncUsers as $syncUser) {
    $login = $syncUser['user_login'];
    
    // ①にはuser_loginが存在しないが、②には存在する
    if (!isset($currentByLogin[$login])) {
        $newUserByLogin[] = $syncUser;
    }
}

writeCSV($newUserByLoginPath, $newUserByLogin, $csvHeaders);
echo "新規ユーザー（user_loginベース）: " . count($newUserByLogin) . "件\n";

// 6. newuser_by_user_email.csv を生成
echo "\nnewuser_by_user_email.csvを生成しています...\n";
$newUserByEmail = [];
foreach ($syncUsers as $syncUser) {
    $email = $syncUser['user_email'];
    
    // ①にはuser_emailが存在しないが、②には存在する
    if (!isset($currentByEmail[$email])) {
        $newUserByEmail[] = $syncUser;
    }
}

writeCSV($newUserByEmailPath, $newUserByEmail, $csvHeaders);
echo "新規ユーザー（user_emailベース）: " . count($newUserByEmail) . "件\n";

// 7. newuser_unknown.csv を生成（被った行のみ）
echo "\nnewuser_unknown.csvを生成しています...\n";
$newUserUnknown = [];
$newUserByLoginEmails = array_column($newUserByLogin, 'user_email');
$newUserByEmailEmails = array_column($newUserByEmail, 'user_email');

foreach ($newUserByEmail as $user) {
    if (in_array($user['user_email'], $newUserByLoginEmails)) {
        $newUserUnknown[] = $user;
    }
}

writeCSV($newUserUnknownPath, $newUserUnknown, $csvHeaders);
echo "新規ユーザー（両方で該当・重複）: " . count($newUserUnknown) . "件\n";

echo "\n処理が完了しました！\n";
echo "生成されたファイル:\n";
echo "  - {$deleteUserShellPath}\n";
echo "  - {$updateUserByLoginPath}\n";
echo "  - {$updateUserByEmailPath}\n";
echo "  - {$updateUserUnknownPath}\n";
echo "  - {$newUserByLoginPath}\n";
echo "  - {$newUserByEmailPath}\n";
echo "  - {$newUserUnknownPath}\n";
