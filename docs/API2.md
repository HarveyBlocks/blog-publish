# API2 文档（依据 PHP 接口实现）

说明：所有接口位于 `/api` 路径；除明确标注外需要登录态（Cookie 会话）。POST 请求主体为 JSON；GET 请求使用查询字符串。为兼容
JavaScript 的 number 精度限制：所有“时间戳（Unix 秒）”均以字符串进行传参与返回；计数类字段（如数量、访问次数）保持为数值。

### POST /user/register.php

| 项目   | 内容       |
|------|----------|
| 接口用途 | 注册并建立登录态 |
| 请求方式 | POST     |
| 参数格式 | JSON     |
| 请求参数 | 见下方请求示例  |
| 响应的值 | 见下方响应示例  |

请求示例

```json
{ "phone": "13900000000", "nickname": "Alice", "password": "p1", "privatePassword": null }
```

响应示例

```json
{ "nickname": "Alice" }
```

### POST /user/login.php

| 项目   | 内容         |
|------|------------|
| 接口用途 | 使用手机号与密码登录 |
| 请求方式 | POST       |
| 参数格式 | JSON       |
| 请求参数 | 见下方请求示例    |
| 响应的值 | 见下方响应示例    |

请求示例

```json
{ "phone": "13900000000", "password": "p1" }
```

响应示例

```json
{ "nickname": "Alice" }
```

### POST /user/logout.php

| 项目   | 内容       |
|------|----------|
| 接口用途 | 退出当前登录会话 |
| 请求方式 | POST     |
| 参数格式 | 无        |
| 请求参数 | 无        |
| 响应的值 | 见下方响应示例  |

响应示例

```json
null
```

### GET /user/self.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 获取当前登录用户信息  |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | 无           |
| 响应的值 | 见下方响应示例     |

响应示例

```json
{ "id": "u_001", "nickname": "Alice", "phone": "13900000000" }
```

### GET /user/is_login.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 判断是否已登录     |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | 无           |
| 响应的值 | 见下方响应示例     |

响应示例

```json
{ "nickname": "Alice" }
```

### GET /user/search.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 按用户ID查询用户详情 |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | id（用户ID）    |
| 响应的值 | 见下方响应示例     |

查询示例

```json
{ "id": "u_001" }
```

响应示例

```json
{ "id": "u_001", "nickname": "Alice", "phone": "13900000000" }
```

### POST /user/update.php

| 项目   | 内容                 |
|------|--------------------|
| 接口用途 | 更新用户资料（昵称、手机号、密码等） |
| 请求方式 | POST               |
| 参数格式 | JSON               |
| 请求参数 | 见下方请求示例            |
| 响应的值 | 见下方响应示例            |

请求示例

```json
{ "id": "u_001", "nickname": "Alice2", "phone": "13900000000", "password": "p2", "privatePassword": null }
```

响应示例

```json
{ "id": "u_001", "nickname": "Alice2", "phone": "13900000000" }
```

### GET /category/direct_children.php

| 项目   | 内容                       |
|------|--------------------------|
| 接口用途 | 获取某分类的直接子分类（空为根）         |
| 请求方式 | GET                      |
| 参数格式 | QueryString              |
| 请求参数 | category（分类ID或 null 表示根） |
| 响应的值 | 见下方响应示例                  |

查询示例

```json
{ "category": null }
```

响应示例

```json
[ { "id": "c_root", "user_id": "u_001", "path": "/未分类", "count": 2 } ]
```

### POST /category/private_children.php

| 项目   | 内容         |
|------|------------|
| 接口用途 | 获取私密分类的子分类 |
| 请求方式 | POST       |
| 参数格式 | JSON       |
| 请求参数 | 见下方请求示例    |
| 响应的值 | 见下方响应示例    |

请求示例

```json
{ "categoryId": "c_private", "privatePassword": "pp" }
```

响应示例

```json
[ { "id": "c_private_child", "user_id": "u_001", "path": "/私密/工作", "count": 1 } ]
```

### GET /category/count_recursively.php

| 项目   | 内容                   |
|------|----------------------|
| 接口用途 | 递归统计分类下笔记数量          |
| 请求方式 | GET                  |
| 参数格式 | QueryString          |
| 请求参数 | category（分类ID或 null） |
| 响应的值 | 见下方响应示例              |

查询示例

```json
{ "category": "c_root" }
```

响应示例

```json
5
```

### GET /category/direct_detail.php

| 项目   | 内容             |
|------|----------------|
| 接口用途 | 获取分类的直接详情      |
| 请求方式 | GET            |
| 参数格式 | QueryString    |
| 请求参数 | category（分类ID） |
| 响应的值 | 见下方响应示例        |

查询示例

```json
{ "category": "c_root" }
```

响应示例

```json
{ "id": "c_root", "user_id": "u_001", "path": "/未分类", "count": 2 }
```

### POST /category/rename.php

| 项目   | 内容      |
|------|---------|
| 接口用途 | 重命名分类   |
| 请求方式 | POST    |
| 参数格式 | JSON    |
| 请求参数 | 见下方请求示例 |
| 响应的值 | 见下方响应示例 |

请求示例

```json
{ "categoryId": "c_root", "category": "/未分类2" }
```

响应示例

```json
{ "ok": true }
```

### POST /category/move.php

| 项目   | 内容                  |
|------|---------------------|
| 接口用途 | 移动分类到新的父分类（null 为根） |
| 请求方式 | POST                |
| 参数格式 | JSON                |
| 请求参数 | 见下方请求示例             |
| 响应的值 | 见下方响应示例             |

请求示例

```json
{ "categoryId": "c_child", "targetParentId": null }
```

响应示例

```json
{ "ok": true }
```

### POST /category/create.php

| 项目   | 内容      |
|------|---------|
| 接口用途 | 创建新分类   |
| 请求方式 | POST    |
| 参数格式 | JSON    |
| 请求参数 | 见下方请求示例 |
| 响应的值 | 见下方响应示例 |

请求示例

```json
{ "category": "/工作", "parentId": "c_root" }
```

响应示例

```json
{ "id": "c_work" }
```

### POST /category/delete.php

| 项目   | 内容      |
|------|---------|
| 接口用途 | 删除分类    |
| 请求方式 | POST    |
| 参数格式 | JSON    |
| 请求参数 | 见下方请求示例 |
| 响应的值 | 见下方响应示例 |

请求示例

```json
{ "categoryId": "c_work" }
```

响应示例

```json
{ "ok": true }
```

### GET /note/category.php

| 项目   | 内容             |
|------|----------------|
| 接口用途 | 获取某分类下的笔记概览    |
| 请求方式 | GET            |
| 参数格式 | QueryString    |
| 请求参数 | category（分类ID） |
| 响应的值 | 见下方响应示例        |

查询示例

```json
{ "category": "c_root" }
```

响应示例

```json
[ { "id": "n_001", "title": "Java Note", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "contentPieces": ["Java","Basics"] } ]
```

### POST /note/private_category.php

| 项目   | 内容           |
|------|--------------|
| 接口用途 | 获取私密分类下的笔记概览 |
| 请求方式 | POST         |
| 参数格式 | JSON         |
| 请求参数 | 见下方请求示例      |
| 响应的值 | 见下方响应示例      |

请求示例

```json
{ "categoryId": "c_private", "privatePassword": "pp" }
```

响应示例

```json
[ { "id": "n_002", "title": "Secure Note", "categoryId": "c_private", "categoryPath": "/私密", "tags": [], "createTime": "1700000200", "modifiedTime": null, "reminderTime": null, "contentPieces": [] } ]
```

### GET /note/detail.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 获取笔记详情      |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | note（笔记ID）  |
| 响应的值 | 见下方响应示例     |

查询示例

```json
{ "note": "n_001" }
```

响应示例

```json
{ "id": "n_001", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "type": 0, "authorId": "u_001", "role": 1, "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "title": "Java Note", "content": "Java Basics" }
```

### GET /note/contributors.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 获取笔记贡献者列表   |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | note（笔记ID）  |
| 响应的值 | 见下方响应示例     |

查询示例

```json
{ "note": "n_001" }
```

响应示例

```json
[ { "user": { "id": "u_001", "nickname": "Alice", "phone": "13900000000" }, "role": "AUTHOR" } ]
```

### POST /note/create.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 创建笔记并生成初始版本 |
| 请求方式 | POST        |
| 参数格式 | JSON        |
| 请求参数 | 见下方请求示例     |
| 响应的值 | 见下方响应示例     |

请求示例

```json
{ "title": "Python Note", "categoryId": "c_root", "type": "markdown", "tags": [], "comment": null, "reminderTime": null, "content": "Python Guide" }
```

响应示例

```json
{ "id": "n_003" }
```

### POST /note/update.php

| 项目   | 内容                     |
|------|------------------------|
| 接口用途 | 更新笔记（生成新版本，必填 comment） |
| 请求方式 | POST                   |
| 参数格式 | JSON                   |
| 请求参数 | 见下方请求示例                |
| 响应的值 | 见下方响应示例                |

请求示例

```json
{ "noteId": "n_003", "comment": "fix typos", "title": "Python Note v2", "content": "Python Guide Updated" }
```

响应示例

```json
{ "ok": true }
```

### POST /note/update_category.php

| 项目   | 内容       |
|------|----------|
| 接口用途 | 修改笔记所属分类 |
| 请求方式 | POST     |
| 参数格式 | JSON     |
| 请求参数 | 见下方请求示例  |
| 响应的值 | 见下方响应示例  |

请求示例

```json
{ "noteId": "n_003", "categoryId": "c_work" }
```

响应示例

```json
{ "ok": true }
```

### POST /note/delete.php

| 项目   | 内容      |
|------|---------|
| 接口用途 | 删除笔记    |
| 请求方式 | POST    |
| 参数格式 | JSON    |
| 请求参数 | 见下方请求示例 |
| 响应的值 | 见下方响应示例 |

请求示例

```json
{ "note_id": "n_003" }
```

响应示例

```json
{ "ok": true }
```

### POST /note/set_reminder_time.php

| 项目   | 内容        |
|------|-----------|
| 接口用途 | 设置或清除提醒时间 |
| 请求方式 | POST      |
| 参数格式 | JSON      |
| 请求参数 | 见下方请求示例   |
| 响应的值 | 见下方响应示例   |

请求示例

```json
{ "noteId": "n_001", "reminderTime": "1700003600" }
```

响应示例

```json
{ "ok": true }
```

### GET /tag/self.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 获取当前用户的所有标签 |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | 无           |
| 响应的值 | 见下方响应示例     |

响应示例

```json
["java","work","python"]
```

### GET /tag/note.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 获取某笔记的标签    |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | note（笔记ID）  |
| 响应的值 | 见下方响应示例     |

查询示例

```json
{ "note": "n_001" }
```

响应示例

```json
["java","work"]
```

### POST /tag/add.php

| 项目   | 内容            |
|------|---------------|
| 接口用途 | 为笔记添加标签（去重追加） |
| 请求方式 | POST          |
| 参数格式 | JSON          |
| 请求参数 | 见下方请求示例       |
| 响应的值 | 见下方响应示例       |

请求示例

```json
{ "noteId": "n_001", "tags": ["backend","work"] }
```

响应示例

```json
{ "ok": true }
```

### POST /tag/delete.php

| 项目   | 内容             |
|------|----------------|
| 接口用途 | 为笔记删除标签（存在则移除） |
| 请求方式 | POST           |
| 参数格式 | JSON           |
| 请求参数 | 见下方请求示例        |
| 响应的值 | 见下方响应示例        |

请求示例

```json
{ "noteId": "n_001", "tags": ["backend"] }
```

响应示例

```json
{ "ok": true }
```

### POST /search/tag.php

| 项目   | 内容                |
|------|-------------------|
| 接口用途 | 依据标签搜索（需同时满足所有标签） |
| 请求方式 | POST              |
| 参数格式 | JSON              |
| 请求参数 | 见下方请求示例           |
| 响应的值 | 见下方响应示例           |

请求示例

```json
{ "tags": ["work"], "privatePassword": null }
```

响应示例

```json
[ { "id": "n_001", "title": "Java Note", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "contentPieces": ["Java","Basics"] } ]
```

### POST /search/complex.php

| 项目   | 内容                       |
|------|--------------------------|
| 接口用途 | 复杂条件搜索（关键词、时间范围、提醒筛选、排序） |
| 请求方式 | POST                     |
| 参数格式 | JSON                     |
| 请求参数 | 见下方请求示例                  |
| 响应的值 | 见下方响应示例                  |

请求示例

```json
{ "search": "Python", "createDateRange": { "start": "2024-01-01", "end": "2024-12-31" }, "modifiedTimeRange": { "start": "2024-01-01", "end": null }, "isReminderNote": false, "reminderTimeRange": null, "sortList": [ { "field": "createTime", "sort": -1 } ] }
```

响应示例

```json
[ { "id": "n_003", "title": "Python Note v2", "categoryId": "c_root", "categoryPath": "/未分类", "tags": [], "createTime": "1700000200", "modifiedTime": "1700000300", "reminderTime": null, "contentPieces": ["Python","Guide"] } ]
```

### GET /notification/after_today.php

| 项目   | 内容           |
|------|--------------|
| 接口用途 | 查询从今日开始的提醒笔记 |
| 请求方式 | GET          |
| 参数格式 | QueryString  |
| 请求参数 | 无            |
| 响应的值 | 见下方响应示例      |

响应示例

```json
[ { "id": "n_001", "title": "Java Note", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": "1700003600", "contentPieces": ["Java","Basics"] } ]
```

### GET /notification/date.php

| 项目   | 内容                           |
|------|------------------------------|
| 接口用途 | 依据提醒时间范围查询                   |
| 请求方式 | GET                          |
| 参数格式 | QueryString                  |
| 请求参数 | after（Unix 秒），before（Unix 秒） |
| 响应的值 | 见下方响应示例                      |

查询示例

```json
{ "after": "1700000000", "before": "1700007200" }
```

响应示例

```json
[ { "id": "n_001", "title": "Java Note", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": "1700003600", "contentPieces": ["Java","Basics"] } ]
```

### GET /notification/future24h.php

| 项目   | 内容           |
|------|--------------|
| 接口用途 | 查询未来24小时内的提醒 |
| 请求方式 | GET          |
| 参数格式 | QueryString  |
| 请求参数 | 无            |
| 响应的值 | 见下方响应示例      |

响应示例

```json
[ { "id": "n_001", "title": "Java Note", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": "1700003600", "contentPieces": ["Java","Basics"] } ]
```

### GET /history/search.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 查询笔记的历史版本列表 |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | note（笔记ID）  |
| 响应的值 | 见下方响应示例     |

查询示例

```json
{ "note": "n_001" }
```

响应示例

```json
[ { "version": 0, "title": "Java Note", "modifiedTime": "1700000100", "modifiedUser": "Alice" } ]
```

### GET /history/detail.php

| 项目   | 内容                      |
|------|-------------------------|
| 接口用途 | 获取笔记某版本的详情              |
| 请求方式 | GET                     |
| 参数格式 | QueryString             |
| 请求参数 | note（笔记ID）、version（版本号） |
| 响应的值 | 见下方响应示例                 |

查询示例

```json
{ "note": "n_001", "version": 0 }
```

响应示例

```json
{ "id": "n_001", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "type": 0, "authorId": "u_001", "role": 1, "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "title": "Java Note", "content": "Java Basics" }
```

### GET /history/back.php

| 项目   | 内容                      |
|------|-------------------------|
| 接口用途 | 回退笔记至指定版本，并返回当前详情       |
| 请求方式 | GET                     |
| 参数格式 | QueryString             |
| 请求参数 | note（笔记ID）、version（版本号） |
| 响应的值 | 见下方响应示例                 |

查询示例

```json
{ "note": "n_001", "version": 0 }
```

响应示例

```json
{ "id": "n_001", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "type": 0, "authorId": "u_001", "role": 1, "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "title": "Java Note", "content": "Java Basics" }
```

### POST /share/token.php

| 项目   | 内容             |
|------|----------------|
| 接口用途 | 生成分享令牌(不会批量生成) |
| 请求方式 | POST           |
| 参数格式 | JSON           |
| 请求参数 | 见下方请求示例        |
| 响应的值 | 见下方响应示例        |

请求示例

```json
{

"noteId": "uuid",

"time": "", // 有效时间长度, 单位s

"role": "", // 权限

"privatePassword": "" // 如果目标note是隐私的, 非null时能, null时不能分享; 如果目标note不是隐私的, privatePassword无所谓

}
```

响应示例（单个令牌）

```json
{
    "token": "jasjdkljklasdjklasjkldfjkl"
}
```

### GET /share/fork.php

| 项目   | 内容           |
|------|--------------|
| 接口用途 | 依据令牌拉取被分享的笔记 |
| 请求方式 | GET          |
| 参数格式 | QueryString  |
| 请求参数 | token（分享令牌）  |
| 响应的值 | 见下方响应示例      |

查询示例

```json
{ "token": "TOKEN_ABC" }
```

响应示例

```json
{ "id": "n_001", "title": "Java Note", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "contentPieces": ["Java","Basics"] }
```

### GET /statistic/top.php

| 项目   | 内容           |
|------|--------------|
| 接口用途 | 获取访问量最高的笔记列表 |
| 请求方式 | GET          |
| 参数格式 | QueryString  |
| 请求参数 | 无            |
| 响应的值 | 见下方响应示例      |

响应示例

```json
[ { "note_id": "n_001", "visitCountSum": 42 } ]
```

### GET /statistic/visited_by_date.php

| 项目   | 内容              |
|------|-----------------|
| 接口用途 | 获取最近 N 天的访问统计   |
| 请求方式 | GET             |
| 参数格式 | QueryString     |
| 请求参数 | latestDay（最近天数） |
| 响应的值 | 见下方响应示例         |

查询示例

```json
{ "latestDay": 7 }
```

响应示例

```json
[ { "note_id": "n_001", "dateRecode": [ { "date": "2024-12-25", "visitCount": 3 } ] } ]
```

### GET /http/info.php

| 项目   | 内容           |
|------|--------------|
| 接口用途 | 获取运行环境信息（调试） |
| 请求方式 | GET          |
| 参数格式 | QueryString  |
| 请求参数 | 无            |
| 响应的值 | 见下方响应示例      |

响应示例

```json
{ "php_version": "8.1.x", "server": "Apache", "os": "Windows" }
```

### POST /file/load_in.php

| 项目   | 内容             |
|------|----------------|
| 接口用途 | 导入文件           |
| 请求方式 | POST           |
| 参数格式 | FormData       |
| 请求参数 | 文件内容（表单文件字段）   |
| 响应的值 | 导入结果（JSON 或文本） |

### GET /file/load_out.php

| 项目   | 内容          |
|------|-------------|
| 接口用途 | 导出文件        |
| 请求方式 | GET         |
| 参数格式 | QueryString |
| 请求参数 | 资源标识        |
| 响应的值 | 文件下载流或文本内容  |

### 模型：NoteOverviewDto

```json
{ "id": "n_001", "title": "Java Note", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "contentPieces": ["Java","Basics"] }
```

### 模型：NoteDetailDto

```json
{ "id": "n_001", "categoryId": "c_root", "categoryPath": "/未分类", "tags": ["java","work"], "type": 0, "authorId": "u_001", "role": 1, "createTime": "1700000000", "modifiedTime": "1700000100", "reminderTime": null, "title": "Java Note", "content": "Java Basics" }
```
