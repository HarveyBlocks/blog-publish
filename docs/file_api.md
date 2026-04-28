# API

## 文件

### 导入Json文件

|      | 描述                                             |
|------|------------------------------------------------|
| 请求方式 | Post                                           |
| 路径   | `/file/in`                                     |
| 请求参数 | json文件 + string 的 privatePassword字符串, 在body里发送 |
| 接收响应 | 无                                              |

### 导出Json文件

|      | 描述                    |
|------|-----------------------|
| 请求方式 | Post                  |
| 路径   | `/file/out`           |
| 请求参数 | 无                     |
| 接收响应 | 一个二进制数据/或字符串, 将其转为后下载 |

# DAO

## 文件

### 导入Json文件

使用insert ignore, 这样插入就不会重复了

```cpp
void upload(string userId, list<string> tokens){
    shareManager.forkAll(userId,tokens);
}
```

### 导出Json文件

? 将所有我创建的笔记, 创建一个token, 然后导出

```cpp
list<string> download(string userId, DownloadDto dto){
    // 自己创建的, 则保存数据
    // 从别人分享过来的, 则保存token
    list<string> tokensOnMyOwn = shareManager.downloadOwnNote(userId, dto);
    list<string> tokenOthers = shareHistoryManager.queryTokens(userId);
    return concat(tokensOnMyOwn, tokenOthers); // tokens, list<string>
}
```

### 上传的文件加载到内存

```php
<?php
require_once "../HttpContext.php";
require_once "../Exceptions.php";

HttpContext::wrap(function (){
    // Check if file was uploaded
    Exceptions::requireExist($_FILES['file'] ,"file not found in body" );
    Exceptions::requireTrue($_FILES['file']['error'] === UPLOAD_ERR_OK,"file upload error");
    $uploadedFile = $_FILES['file']['tmp_name'];
    $extractDir = __DIR__ . '/uploads_' . uniqid(); // temporary folder
    mkdir($extractDir);

    // Extract the zip
    $zip = new ZipArchive();
    if ($zip->open($uploadedFile) === TRUE) {
        $zip->extractTo($extractDir);
        $zip->close();
    } else {
        http_response_code(400);
        echo json_encode(["error" => "Failed to open ZIP file"]);
        exit;
    }

    // Read all JSON files and decode
    $objects = [];
    foreach (glob("$extractDir/*.json") as $jsonFile) {
        $jsonData = file_get_contents($jsonFile);
        $decoded = json_decode($jsonData);
        if ($decoded !== null) {
            $objects[] = $decoded;
        }
    }

    // Clean up temp files
    array_map('unlink', glob("$extractDir/*.json"));
    rmdir($extractDir);

    // Return as JSON array
    return $objects;
},'POST');

```

```html
<form id="uploadForm" enctype="multipart/form-data">
    <input type="file" name="file" accept=".zip" />
    <button type="submit">Upload</button>
</form>

<pre id="output"></pre>

<script>
	document.getElementById('uploadForm').onsubmit = async (e) => {
		e.preventDefault();
		const formData = new FormData(e.target);
		const res = await fetch('/api/file/load_in.php', { method: 'POST', body: formData });
		const json = await res.json();
		document.getElementById('output').textContent = JSON.stringify(json, null, 2);
	};
</script>

```

### 内存数据转为文件下载

```html
<a href="http://localhost/api/file/out" download>导出</a>
```

```php
<?php
header('Access-Control-Allow-Origin: *');
header('Access-Control-Allow-Methods: GET, POST, PUT, DELETE, OPTIONS');
header('Access-Control-Allow-Headers: Content-Type, Authorization');
header('Content-Type: application/json');

$a["A"] = 1;
$a["B"] = 2;
$a["C"] = 3;
echo json_encode($a);
```

```php
<?php
require_once("../HttpContext.php");

// Step 1: Create 3 objects
$object1 = (object)[
    "name" => "John",
    "age" => 30,
    "email" => "john.doe@example.com"
];

$object2 = (object)[
    "name" => "Jane",
    "age" => 25,
    "email" => "jane.smith@example.com"
];

$object3 = (object)[
    "name" => "Alice",
    "age" => 28,
    "email" => "alice.williams@example.com"
];

// Step 2: Convert objects to JSON format
$json1 = json_encode($object1);
$json2 = json_encode($object2);
$json3 = json_encode($object3);

// Step 3: Save the JSON objects to files
file_put_contents('object1.json', $json1);
file_put_contents('object2.json', $json2);
file_put_contents('object3.json', $json3);

// Step 4: Create a zip archive with the JSON files
$zip = new ZipArchive();
$zipFilename = 'objects.zip';

if ($zip->open($zipFilename, ZipArchive::CREATE) === TRUE) {
    $zip->addFile('object1.json');
    $zip->addFile('object2.json');
    $zip->addFile('object3.json');
    $zip->close();
}

// Step 5: Send the zip file to the frontend for download
header('Content-Type: application/zip');
header('Content-Disposition: attachment; filename="' . $zipFilename . '"');
header('Content-Length: ' . filesize($zipFilename));
readfile($zipFilename);

// Clean up by deleting the temporary files after download
unlink('object1.json');
unlink('object2.json');
unlink('object3.json');
unlink($zipFilename);
```
