## 模型

### formatted_date

字符串

`yyyy-MM-dd`

### date_time

date_time统统使用timestamp的字符串

### RegisterDto

```json
{
  "phone": 18291030102,
  "nickname": "my name",
  "password": "123456",
  "privatePassword": "对隐私分类下的笔记的权限的密码"
}
```

### LoginDto

```json
{
  "phone": 18291030102,
  "password": "123456"
}
```

### UserDto

```json
{
  "id": "uuid",
  "nickname": "unknown",
  "phone": "14291020033"
}
```

### UserUpdateDto

```json
{
  "id": "uuid...",
  "nickname": "unknown",
  "phone": "15249294213",
  "password": "new password",
  "privatePassword": "对隐私分类下的笔记的权限的密码"
}
```

除了id外的某个字段如果设置成`null`, 表示这个字段不会被更新

### ReminderTimeUpdateDto

```json
{
    "noteId": "uuid",
    "reminderTime": "21231231", // 时间戳, 单位s, 如果是过去的时间则更改不生效
    // 如果是null 则表示取消设置的提醒功能
}
```

### GenerateTokenDto

```json
{
    "noteId": "uuid",
    "time": "", // 有效时间长度, 单位s
    "role": "", // 权限
    "privatePassword": "" // null 表示不分享隐私的
}
```

### DownloadDto

```json
{
    "time": "", // 有效时间长度, 单位未定
    "role": "", // 权限
    "privatePassword": "" // null 表示不分享隐私的
}
```

### NoteStatisticDto

```json
{
  "note_id": "uuid",
  // note id
  "visitCountSum": 123
}
```

### NoteDayVisitStatisticDto

```json
{
  "note_id": "uuid",
  // note 的 id
  "dateRecode": [
    {
      "date": "2024-10-11",
      "visitCount": 12
    },
    {
      "date": "2024-10-13",
      "visitCount": 1
    },
    {
      "date": "2024-10-14",
      "visitCount": 2
    }
  ]
}
```

### CategoryDto

```json
{
  "id": "uuid...",
  "userId": "uuid",
  "path": "/未分类",// 全路径
  "count": 12,
  // 直接笔记个数, 不考虑子目录
}
```

### PrivateCategorySearchDto

```json
{
    "privatePassword": "隐私分类独特的密码",
    "categoryId": "uuid"// 作为parent的id, 查询孩子的信息
}
```

### CategoryMoveDto

```json
{
  "categoryId": "目标的ID",
  "targetParentId": "uuid" // 更新后的父亲分类的ID
  // 必须是本用户的category, 否则不承认
  // 可以为null, 表示根目录
}
```

### CategoryRenameDto

```json
{
  "categoryId": "目标的ID",
  "category": "新path",  // 不得包含特殊字符 `/`, 不得是空字符串
}
```

### CategoryCreateDto

```json
{
  "category": "本path", // 不得包含特殊字符 `/`, 不得是空字符串
  "parentId": "uuid" // 父亲分类的ID
  // 必须是本用户的category, 否则不承认
  // 可以为null, 表示根目录
}
```

### HistoryOverviewDto

```json
{
    id: "uuid...",
    version: 0,
    noteId: "noteId uuid...",
    userId: "执行这个更新的用户", 
    comment: "....", 
    modifiedTime: "2024-12-22"
}
```

### TagWriteDto

```json
{
    "noteId": "note的id",
    "tags": ["tag1","tag2","tag3"]
}
```

### TagSearchDto

```json
{
    "tags": [
        // tag的名字
    ],
   privatePassword: "", // null 表示不对私密的笔记进行查询
}
```

### SearchDto

```json
{
    // null 表示不关心
  "search": "搜索的关键字",
    // on title category content tag
  "createTimeRange": {
    "start": "1970-1-1",
    "end": "2050-1-1"
  },
   privatePassword: "", // null 表示不对私密的笔记进行查询
  "modifiedTimeRange": {
    "start": "1970-1-1",
    "end": "2050-1-1"
  },
  "isReminderNote": true, // null 表示不关心, 都可以查 
    // true 表示必须是, false 表示必须不是
  "reminderTimeRange": {
    "start": "179846511656", // 时间戳, 单位s
    "end": "179846511656"  // 时间戳, 单位s
  },
  // reminderTime在 isReminderNote 为 false 的时候为 null
  "sortList": [
    {
      "field": "createTime",
      // 可选 createTime/modifiedTime/category/title
      "sort": 1
      // 升序
    },
    {
      "field": "title",
      // 创建时间/更新时间/分类/标题/正文/标签
      "sort": -1
      // 降序
    }
  ]
}
```

### NoteOverviewDto

```json
{
  "id": "uuid",
  // note id
  "categoryId": "uuid",
  // note 所属的 category 的 id
  "categoryPath": "/工作/后端",
  // 这是category的路径
  "tags": [
    "后端",
    "工作",
    "学习",
    "日志"
  ],
  "createTime": "",
  "reminderTime": "", // 时间戳, 单位s
  // reminderTime 可能为null, 表示这个笔记不具备通知功能
  "title": "title",
  "modifiedTime": "",
  "contentPieces": [
      "...","...","..."
  ] 
  // 正文的片段, 如果是复杂查询, 则是与查询关键字的目标文本, 及其上下文
  // 例如查询 Java, 那么
  // "contentPieces": ["Java是编译型语言", "编程语言Java很好", "许多人喜欢Java"]
  // pieces 的个数不限, 上下文长度不限
  // 如果不是复杂查询, 也就是与关键字无关的情况, 利于利用分类列出多个NoteOverview
 // 那么其值: "contentPieces": ["本文是一篇介绍Java这一编程语言的笔记, 有助于记录自己的学习"]
 // 数组里就只有一个字符串元素了, 是文章开头的一段话
 // 一般字符串给的会偏长一点, 前端依据页面长度进行裁切, 然后加上...
}
```

### NoteDetailDto

```json
{
  "id": "uuid",
  "categoryId": "uuid",
  "categoryPath": "/工作/后端",
  "tags": [
    "后端",
    "工作",
    "学习",
    "日志"
  ],
  "type": "MARKDOWN", // markdown or rich text 
  "authorId": "uuid",
  "role": 0, // 0|1|2: Author|Writable|Readable
  "createTime": "",
  "modifiedTime": "",
  "reminderTime": "", // 时间戳, 单位s
  "title": "title",
  // reminderTime 可能为null, 表示这个笔记不具备通知功能
  "content": "..." // 正文内容
}
```

[文档问题] 此处 type 为全大写 MARKDOWN，但 NoteCreateDto 使用 "markdown"（小写），DAO 文档亦出现 RICH_TEXT/markdown
大小写不一致；实现将统一接受大小写并在入库时存储为全大写以避免歧义。

### ContributorDto

```json
{
    "user": {
        // userDto
    },
    "role": "author" 
}
```

### NoteCreateDto

```json
{
  "title": "title",
  "categoryId": "uuid",
  "type": "markdown",// "rich_text" or "0|1"?
  "tags": [
    "后端",
    "工作",
    "学习",
    "日志"
  ], // 可以空, 不可null
    "comment": "对这个创建的笔记的描述", 
  "reminderTime": "", // 时间戳, 单位s
  // reminderTime 可能为null, 表示这个笔记不具备通知功能
  "content": "..." // 正文内容
  // 客户端需要自己判断content是否是放在隐私分类中
  // 如果判断是, 客户端自己加密后传给服务器
  // 在把笔记从非隐私分类转移隐私时客户端要发起一个更新文本加密请求
  // 在把笔记从隐私分类转移非隐私时客户端要发起一个更新文本解密请求
}
```

### NoteUpdateDto

```json
{
    noteId: "noteId uuid...",
    comment: "....", // 描述这个更新是更新了个啥
    title: "", // 如果没有更改, 就为null
    content: "", // 如果没有更改, 就为null, 如果有变更, 就是一整个新的content
}
```

### NoteUpdateCategoryDto

```json
{
    noteId: "noteId uuid...",
    categoryId: "category id"
}
```

