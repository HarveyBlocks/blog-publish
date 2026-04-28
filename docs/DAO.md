# DAO

专门做后端数据处理逻辑的一些备注和笔记

1. 使用CPP风格的伪代码
2. 伪代码没有严格遵守代码规范
3. CPP的伪代码可能存在小错误和不严谨
4. 转换成PHP的时候注意应该符合PHP的代码命名规范
5. 灵活运用PHP特性, 不必完全遵循伪代码约束(基础逻辑要保持一致, 以防Bug)
6. SQL语句只是表达一个大概的意思, 需要补充和优化
7. 规范: SQL查询多个结果, 返回空集合, 而不是返回null
8. 规范: 如果查找的结果不存在, 一般情况下都需要`Exceptions::requireExist($obj,"XXX不存在")` 进行检查

## 规范

```cpp
class Manager{
    // set 其他可能会用到的manager
	virtual init(ApplicationContext context) = 0;    
}
// 构造器必须是空函数
class XXXManager: public Manager{
}


```

Manger的构造器应当都是空参构造

Manager使用init来完成依赖注入

查询不到时抛错, 使用Exceptions::requireExist来抛出异常

SQL 示例仅为意向表达，未包含参数绑定与索引设计细节；实现时需使用预编译与必要索引以保证性能与安全。

## 用户

### 数据库

```json
{
    
    "tb_user": [
        {
            "id":"uuid...", 
            "phone": "12312321",
            "nickname": "aaa", 
            "password": "密码, 暂时不考虑数据库加密", 
            "privatePassword": "对隐私分类下的密码"
        }
    ]
}
```

索引

- 唯一 phone

### 注册

注册

需要同时创建几个默认的分类

```cpp
void register(RegisterDto registerDto){
    string userId = generatorUUID();
    User user = new(
        userId, 
        registerDto.phone,
        registerDto.nickname,
        registerDto.password,
        registerDto.privatePassword
    );
    saveToBd("insert into tb_user(...) value($user)");
    categoryManager.generatorDefault(userID);
    return user.nickname;
}
```

### 登录

```cpp
string login(LoginDto loginDto){
    User user = "select password from tb_user where phone = ${loginDto.phone}".one();
    if(user不存在){
        throw ServerExceptuion(403, "账号不存在");
    }
    if(user.password!=loginDto.password){
        throw ServerExceptuion(403, "账号或密码错误");
    }
    return user.nickname;
}
```

### 依据ID查询用户信息

```cpp
UserDto find(string userId){
    User user = "select * from tb_user where id = ${userId}".one();
    if(user不存在){
        throw ServerExceptuion(404, "查询不存在的用户信息");
    }
    return UserDto::adapt(user); // 静态方法调用
}
```

### 更改用户信息

```cpp
UserDto update(UserUpdateDto userUpdateDto){
    "update tb_user set {userUpdateDto} where id = ${userUpdateDto.id}";
    User user = "select * from tb_user where id = ${userUpdateDto.id}".one();
    if(user不存在){
        throw ServerExceptuion(404, "查询不存在的用户信息");
    }
    return UserDto::adapt(user); // 静态方法调用
}
```

### 验证隐私密码

```cpp
bool vertifyPrivatePassword(string userid, string privatePassword){
    User user = "select privatePassword from tb_user where id = ${userid}".one();
    if(user不存在){
        throw ServerExceptuion(404, "账号不存在");
    }
    return user.privatePassword==privatePassword;
}
```

## 笔记分类

### 数据库

```json
{
  "categories": [
    {
      "id": "uuid...",
      "userId": "uuid",
      "path": "/未分类",
      "count": 12
    },
    // 创建用户时默认产生
    {
      "id": "uuid...",
      "userId": "uuid",
      "path": "/工作",
      "count": 1
    },
    // 创建用户时默认产生
    {
      "id": "uuid...",
      "userId": "uuid",
      "path": "/私密",
      "count": 1
    },
    // 创建用户时默认产生
    {
      "id": "uuid...",
      "userId": "uuid",
      "path": "/最近删除",
      "count": 1
    },
    // 创建用户时默认产生
    {
      "id": "uuid...",
      "userId": "uuid",
      "path": "/学习笔记",
      "count": 1
    },
    // 用户自定义增加产生
    {
      "id": "uuid...",
      "userId": "uuid",
      "path": "/学习笔记/PHP笔记",
      // 存储的时候使用路径. 前端渲染的时候使用多级文件树状结构
      // 规范, 最前面必须加/符, 表示根目录(根目录不在前端渲染, 是逻辑上的) 
      "count": 1
      // 如果分类下还存在文件则不允许删除
    }
    // 用户自定义增加产生
  ]
}
```

- 笔记创建时不指定分类, 则默认放在未分类下

- 笔记回收站

    - 删除的笔记移入“最近删除”分类下

    - 在“最近删除”分类下再次删除则真正删除数据

      这种删除是逻辑删除, 数据库中依然存在数据, 逻辑删除后前端不进行渲染, 请求也无法获取, 但数据依旧存在

索引

- 唯一 用户ID-path

### 静态方法

```cpp
static bool CategoryManager::isChildOrSelf(string path,string parentPath){
    return path.startWith(parentPath);
}
```

### [private]用路径查询分类下的一级子分类

```cpp
list<CategoryDto> searchChildren(string userId,string parentPath){
    number prePathLen = parent.path.length+1;
    return "select id,path,count from tb_category where "+ 
        " user_id = ${userId} and path like '${parent.path}/%'"
        // 增加一个条件用以排除孙子
        " and not CONTAINS(SUBSTR(parentPathLen,0,${prePathLen}),'/')".list();
}
```

### 查询分类下的一级子分类

```cpp
list<CategoryDto> searchDirectChildren(string userId, string categoryId){
    string parentPath;
    if(categoryId==null){
        // 表示查询根目录下的'
        parentPath = "/";
    } else {
        CategoryDto parent = findById(userId, categoryId);
        if(parent不存在){
            throw ServerException(404, "不存在的父分类");
        }
        parentPath = parent.path;
        if(CategoryManager::isChildOrSelf(DEFAULT_CATEGORY.PRIVATE, parentPath)){
            throw ServerException(403, "权限不足, 不得以这个API访问!");
        }
    }
    List<Category> children = searchChildren(userId,parentPath);
    return children.map(CategoryDto::adapt).toList();
}
```

### 查询隐私分类下的一级子分类

```cpp
list<CategoryDto> searchPrivateChildren(
    string userId, PrivateCategorySearchDto dto){
    if(dto.categoryId==null){
        throw ServerException(406, "普通分类, 应当以普通的APi查询!")
    } 
    CategoryDto parent =  findById(userId, dto.categoryId);
    if(parent不存在){
        throw ServerException(404, "不存在的父分类");
    }
    string parentPath = parent.path;
    if(!CategoryManager::isChildOrSelf(parentPath, DEFAULT_CATEGORY_PRIVATE)){
        throw ServerException(406, "普通分类, 应当以普通的APi查询!");
    }
    if(!userManager.vertifyPrivate(userId, dto.privatePassword)){
        throw ServerException(403, "隐私密码错误!");
    }
    List<Category> children = searchChildren(userId, parentPath);
    return children.map(CategoryDto::adapt).toList();
}
```

### 查询分类下的笔记个数(包括孙子等)

```cpp
number countChildrenRecursively(string userId,string categoryId){
    string parentPath;
    if(categoryId==null){
        // 统计根目录的
        parentPath="/";
    } else{
    	CategoryDto parent = findById(userId, categoryId);
        if (parent不存在) {
            throw ServerException(404, "不存在的父分类");
        }
        parentPath = parent.path;
    }
    number childrenRecursivelyCount =  "select sum(count) from tb_category where "+ 
        " user_id = ${userId} and path like '${parent.path}%' ".one();
    return childrenRecursivelyCount;
}
```

注意`'${parent.path}%'`和`'${parent.path}/%'`的区别

- `'${parent.path}%'` 表示包括本目录及其子目录(递归)
- `'${parent.path}/%'` 表示不包括本目录的子目录(递归)

### [private]更新子分类

```cpp
void updateChildren(string userId, string oldPath){
    number oldPathLen = oldPath.length();
    " update tb_category set path = cancat("+
    " newPath,"+
    " substr(path,${oldPathLen}, len(path)) "+
	" ) where user_id=${userId} and path.startWith(${oldPath});"
}
```

### 将一个分类移动到另一个分类下

只要子分类改路径就行了

```cpp
void updateCategory(string userId, CategoryMoveDto dto){
    string oldPath = findById(userId, dto.categoryId).path;
    Exceptions::requireExist(oldPath,"...");
    string targetParent = findById(userId, dto.targetParentId).path;
    Exceptions::requireExist(targetParent,"...");
    string newPath = targetParent+oldPath.substr(path.last_index_of('/'),oldPath.length());
    updateChildren(userId, oldPath);
}
```

```sql
update tb_category set path = ${newPath} where id = ${dto.categoryId} and user_id=${userId};

```

### 改变分类的名字

```cpp
void renameCategory(string userId, CategoryRenameDto dto){
    string oldPath = findById(userId, dto.categoryId).path;
    Exceptions::requireExist(oldPath,"...");
    string newPath = oldPath.substr(0, path.last_index_of('/')+1) + dto.category;
    updateChildren(userId, oldPath);
}
```

```sql
update tb_category set path = ${newPath} where id = ${dto.categoryId} and user_id=${userId};
```

### 新增类别

```cpp
string createCategory(string userId, CategoryCreateDto dto){
    string parentPath;
    if(dto.parentId==null){
        parentPath = '';
    }else{
        parentPath = findById(userId, dto.categoryId).path;
        if(parentPath不存在){
            throw ServerException(404, "父分类不存在");
        }
    }
    Category category = new(
    	id: generateUUID(),
        userId: userId,
    	path: parentPath + "/" + dto.category
    );
    "insert into category(...) values(${category});"
    return category.id;
}
```

### 删除类别

```sql
-- 删除类别和子类别
delete from tb_category where 
	user_id = current_user and path like "\${path}%" ;
-- 删除有关笔记
```

如果存在笔记就不能删除, 如果是空类别的可以删除

### 生成默认的笔记分类

```cpp
void createDefaultCategory(userId);
```

- 未分类
- 工作
- 回收站
- 隐私

### 依据ID查询分类

```cpp
CategoryDto findById(string userId, string categoryId){
    return "select id,path,count,userId from tb_category where " + 
        " id = ${categoryId} and user_id = ${userId}".one();
}
```

### 将一个 分类 递归地拷贝到目标用户的名下

返回创建完毕后的categoryId

```cpp
string copyCategoryTo(string targetUserId, string sourceCategoryId){
    string path = findById(targetUserId, sourceCategoryId).path;
	list<string> paths = ....; // 例如 "/A/B/C" -> {"/A/B/C","/A/B","/A"}
    list<Category> catrgories = paths.map(p->new Category(
    	id: generatorUUID(),
        userId: targetUserId,
        path: p,
        count: 0
    ));
    "insert into tb_category(id,userId,path,count) value("+
        catrgories.join(",")
        +")"; // TODO user_id 和 path 的联合字段, 如果已存在, 则不插入
    return "select id from tb_category where" + 
        " user_id = ${targetUserId} and path = ${paths[0]}".one();
}
```

### 增加计数

```cpp
void increseCategoryCount(string categoryId, number delta){
    "update tb_category set count = count + ${delta} "+
        "where id = ${categoryId} and deleted = false";
}
```

## 笔记-分类关联/Role

### 数据库

考虑到共享, 可能一个文件各自拥有自己的分类

分类中有用户信息的

- 笔记ID
- 分类ID
- Role
    - 创建者Author 0
    - 可读
    - 可写
- 联合主键 note_id, category_id

索引

- 联合主键就够用note_id, category_id

### 查询权限

```cpp
private RoleEntity queryRoleEntity(string userId, string noteId){
    return  "SELECT r.role, r.category_id as categoryId"+
		" FROM tb_role r"+
		" INNER JOIN tb_category c ON r.category_id = c.category_id"+
		" WHERE c.user_id = ${userId} AND r.note_id = ${noteId}"
		.one();
}

Role queryRoleByCategory(string categoryId, string noteId) {
    return "select role from tb_role where note_id = ${noteId} and " + 
        " category_id =  ${categoryId}".one();
}

```

### 查询分类下的笔记

```cpp
list<string> queryNoteIds(string categoryId) {
    return "select node_id from tb_role where category_id = ${categoryId};".list();
}
```

### 添加

```cpp
void insert(string noteId,string categoryId, Role role){
  "insert into tb_role(category_id,note_id,role) values(${categoryId},${noteId},${role})"   
}
```

### 更改笔记的分类

对于删除, 是从分类移动到垃圾桶, 还是真删除, 这个工作前端来做

记得更改count

==移动更换分类, 也是需要历史记录的==, 真的吗? 值得商榷

- 如果分类存在, 则更换categoryId
- 如果分类不存在, 递归地创建分类
- 减少旧分类的count
- 增加新分类的count

```cpp
void moveNoteCategory(string userId, NoteUpdateCategoryDto dto){
    RoleEntity entity = queryRoleEntity(userId, dto.noteId);
    Exceptions::requireExist(entity, "...");
    Exceptions::requireTrue(!entity.role.readable(),"...",403);
    categoryManager.increseCategoryCount(entity.categoryId, -1);
    "update tb_role set category_id = ${dto.categoryId} where  note_id = ${dto.note_id} and category_id = ${entity.categoryId}"
    categoryManager.increseCategoryCount(dto.categoryId, 1);
    
}
```

### 调度删除Note

是创建者还是被分享者有不同逻辑

如果发现笔记不在垃圾桶分类下, 后端也不会检查

记得减少count

- 创建者, 真删除
    - 删除历史记录否?
    - 删除所有有关的分类上的count
- 被分享者
    - 删除fork的记录
    - 删除笔记分类关联
    - 减去分类上的count

```cpp
Role dispatchDeleteNote(string userId, string noteId){
    RoleEntity entity = queryRoleEntity(userId, dto.noteId);
    if(entity.role.author()){
        "delete from tb_role where note_id = ${noteId}"
    }else{
        "DELETE FROM tb_role"
			" WHERE note_id = ${noteId}"
    		" AND category_id = ${entity.categoryId}";
    }
    categoryManager.increseCategoryCount(entity.categoryId, -1);
    return entity.role;
}
```

### 查找作者

```cpp
string findAuthor(string noteId){
    return "select c.user_id as authorId from tb_role r"+
        "JOIN tb_category c ON c.id = r.category_id "
        "where r.note_id = ${noteId} and role = ${Role.Author}".one()
}
```

```cpp
map<string,string> findAuthors(list<string> noteIds){
    return "select r.note_id, c.user_id as authorId from tb_role r"+
        "JOIN tb_category c ON c.id = r.category_id "
        "where r.note_id in ${noteIds} and role = ${Role.Author}".list()
        .grouping(Result::noteId);
}
```

## 笔记标签

- 用户ID
- 笔记ID
- 标签字符串

便于查询(由于UUID也是字符串, 用ID做一个中间引用并不会对效率有提升, 故标签字符串就直接上了)

三个在一起算一个主键

重复插入不报错, 忽略

索引

- 联合主键 用户ID-笔记ID-字符串

### 查询当前用户在使用的所有标签

```cpp
list<string> queryByNote(string userId){
    return "select tag from tb_tag where user_id = ${userId}".list();
}
```

### 给XX笔记删除XX标签

```cpp
void deleteTags(string userId, TagWriteDto dto) {
    // 有多个
    string noteId = dto.noteId;
    string tags = dto.tags.join(",","(",")");
    "delete from tb_tag where user_id = ${userId} and note_id = ${noteId} and tag in ${tags}"
}
```

### 给XX笔记增加XX标签

```cpp
void addTags(string userId, TagWriteDto dto) {
    string noteId = dto.noteId;
    string values = dto.tags.map(t->new TagEntity(
    	userId: userId,
        noteId: noteId,
        tag: t
    )).join(",","(",")");
    "insert OR IGNORE into tb_tags(user_id,note_id,tag) value"+values+";";
    //OR IGNORE 出现重复的就忽略
}
```

### 对于用户-笔记联合查询有关标签

```cpp
list<string> queryByNote(string userId, string noteId){
    return "select tag from tb_tag where user_id = ${userId} and note_id = ${note_id}".list();
}
```

### 对于用户-笔记联合查询多个标签

```cpp
map<string,list<string>> queryByNotes(string userId,list<string> noteIds){
    return "select note_id, tag from tb_tag
     		where user_id = ${userId} and note_id in '${noteIds.join()}' "
    		.list().grouping(TagEntity::noteId);
}
```

### 拷贝笔记标签到当前用户

```cpp
void copyTags(string targetUserId,string sourceUserId, string noteId){
    // 把noteId中对targetUserId的部分插入
    list<Tag> tags = queryByNote(string sourceUserId, string noteId).map(t->new Tag(
    	userId: targetUserId,
        noteId: noteId,
        tag: t
    ));
    "insert into tb_tag(user_id,note_id,tag) value("+
        tags.join(",")
        +")";
    // 能不能一次SQL搞定?
}
```

### 查询满足所有标签的NoteIds

```cpp
list<string> searchNoteSatisfyAllTags(string userId, list<string> tags){
    return  // 原理如下SQL
}
```

```sql
SELECT note_id
FROM tb_tag
WHERE user_id = ${userId}
  AND tag IN ${tags}
GROUP BY note_id
HAVING COUNT(DISTINCT tag) = ${tag.size()};
```

## 笔记

### 数据库

```json
{
    "notes": [
        { 
            "id": "uuid...", 
            "createTime": "2024-12-20", 
            "reminderTime": null,
        	"type": "RICH_TEXT", // 富文本, 必须开始时就决定, 后期不得更改
            "deleted": false // 逻辑删除, 避免级联多个版本的删除
        },
        {
            "id": "uuid...", 
            "createTime": "2024-12-21", 
            "reminderTime": null,
        	"type": "markdown",
            "deleted": false // 逻辑删除
        },
        { 
            "id": "uuid...", 
            "createTime": "2024-12-22", 
            "reminderTime": "16546546161566", // 提醒时间, nullable, 表示这个笔记不起提醒作用
            // 时间戳, 单位s
        	"type": "markdown",
            "deleted": false // 逻辑删除
        }
    ]
}
```

- 查看子分类, 可以用 **like** 匹配, 只看一级的, 后端查询数据库的时候, 不应该把孩子的孩子查出来

  where like "/grand/parent/\*" and not like "/grand/parent/\*/\*"

索引

- 主键
- createTime-reminderTime

[文档问题] type 字段大小写不一致（RICH_TEXT vs markdown）；Model.md 中 NoteDetailDto 使用 MARKDOWN（全大写），NoteCreateDto
使用 "markdown"（小写）。实现需统一大小写策略并注释说明。
[文档问题] 表结构未给出具体 SQL 定义与索引；实现需明确字段名（建议 snake_case，如
create_time、reminder_time、type、deleted）并创建必要索引。
[文档问题] 仅示例 notes JSON，未说明与 role/category 的外键/约束；实现将依据 RoleManager/CategoryManager 的现有接口进行权限与路径校验。

### 依据ID查询粗略信息

```cpp
Note findById(string noteId){
    return "select * from tb_note where id = ${noteId} and deleted = false".one();
}
```

[文档问题] 返回值未定义（对象/映射）；实现以关联数组返回结果，不存在则抛出 404 ServerException。

### 依据IDs查询粗略信息

```cpp
list<Note> findByIds(list<string> noteIds){
    return "select * from tb_note where id in ${noteIds} and deleted = false".list();
}

```

[文档问题] 批量查询需使用单条 SQL 的 IN 子句和预编译参数绑定，避免 N+1。

### 简单插入存储

```cpp
void save(Note entity){
    "insert into tb_note(....) value(${entity})";
}
```

[文档问题] 未定义必填字段；实现要求至少包含 id、createTime、type，deleted 默认 0，reminderTime 可为 null。
[文档问题] 未说明批量插入；若需批量插入，应采用多 VALUES 单条 SQL。

### 设置提醒时间

```cpp
void setReminderTime(string userId, ReminderTimeUpdateDto dto){
    RoleEntity entity = roleManager.queryRoleEntity(userId,dto.noteId);
    // 通知不能是私密的
    string path = categoryManager.findById(userId,entity.categoryId).path;
    if(dto.reminderTime==null){
        // 取消功能
        "update tb_note set reminder_time = null "+
        	"where note_id = ${dto.noteId} and deleted = false"
        return;
    }
    bool privateCategory = CategoryManager::isSelfOrChild(path, CategoryManager::PRIVATE_PATH);
    Exceptions::requireTrue(!privateCategory, "私密和通知不允许同时"); // 私密和通知不允许同时
   	Exceptions::requireTrue(entity.role.author(), "权限不足, 只有创建者才能更改提醒时间", 403);
    if(dto.reminderTime 比 now() 早){
        return; // 忽略
    }
    "update tb_note set reminder_time = ${dto.reminderTime} "+
        "where note_id = ${dto.noteId} and deleted = false"
}
```

[文档问题] 字段名不一致：此处使用 note_id，前文示例为 id；实现统一使用 id 字段。
[文档问题] CategoryManager 方法名与现有实现不同（isSelfOrChild vs isChildOrSelf）；实现将使用现有 isChildOrSelf，并在代码注释中说明。
[文档问题] 仅作者可改提醒时间的规则合理，但未定义枚举/值；实现使用 Role 枚举（AUTHOR/READ/WRITE）。
[文档问题] 时间比较单位为秒的字符串；实现中将按整数秒比较。

## 笔记版本

### 数据库

```json
{
    noteVersions: [// 各个不同版本的编辑记录, 为了支持版本回退
        {
            id: "uuid...",
            version: 0,
            noteId: "noteId uuid...",
            userId: "执行这个更新的用户的uuid", 
            comment: "....", // 用户必填的信息, 用于描述这次版本的主要改动
            title: "示例笔记 1", 
        	content: "这是笔记内容 1",
            modifiedTime: "2024-12-22", 
        },{
            id: "uuid...",
            version: 1,
            noteId: "noteId uuid...", 
            userId: "执行这个更新的用户UUID...", 
            comment: "....", // 用户必填的信息, 用于描述这次版本的主要改动
            title: null, // 表示比前一个版本不更新
        	content: null,
            modifiedTime: "2024-12-23", 
        },{
            id: "uuid...",
            version: 2,
            noteId: "noteId uuid...",
            userId: "执行这个更新的用户", 
            comment: "....", 
            title: null, 
        	content: "这是笔记内容 11",
            modifiedTime: "2024-12-24", 
        },{
            id: "uuid...",
            version: 0,
            noteId: "noteId uuid...",
            userId: "执行这个更新的用户", 
            comment: "....", 
            title: "示例笔记 2", 
        	content: "这是笔记内容 2",
            modifiedTime: "2024-12-22", 
        },{
            id: "uuid...",
            noteId: "noteId uuid...",
            version: 0,
            userId: "执行这个更新的用户uuid", 
            comment: "....", 
            modifiedTime: "2024-12-22", 
            title: "示例笔记 3", 
        	content: "这是笔记内容 3",
        },
    ]
}
```

由于支持富文本存储和Markdown文本存储

文本内容格式设计, 下面是几种可选方案, 选择最合适, 最方便的一种

- 存储Markdown文件在数据库
- 如果是富文本, 则存储HTML文件

版本更新

- 文档版本更新, 一个更新操作如果没有进行实质性的更新, 则用null表示
- 如果后端发现一个位置上是null, 就往前找, 直到非null为止
- 比如用户查看version x的更改
- 也就是说, version <= x 的, 且 title非null , 且version最大的记录的title字段填充title值返回前端, noteId也是, content也是

查看分类category下的文件

- 遍历每一个note
- 依据每个noteId, 查看其version最大的, 且categoryId不为null的version是不是和目标category.id相等
- 相等则返回这个noteId, 如果有必要, 则再拿着noteId去version表取获取title等

支持查看文件历史概览

选中某个历史概览后可以概览本笔记(＜= version查询)

索引

- note_id-version-user_id

### 依据NoteID查询某次版本之前的版本

LatestNote

```json
{
    title: "示例笔记 3", 
	content: "这是笔记内容 3",
    modifiedTime: "2024-12-22"
}
```

```sql
SELECT
    (SELECT title FROM tb_note_version 
     WHERE note_id = ${noteId} AND title IS NOT NULL AND version <= ${version}
     ORDER BY version DESC LIMIT 1) AS title,
    (SELECT content FROM tb_note_version 
     WHERE note_id = ${noteId} AND content IS NOT NULL AND version <= ${version}
     ORDER BY version DESC LIMIT 1) AS content,
    (SELECT modified_time FROM tb_note_version 
     WHERE note_id = ${noteId} AND version <= ${version}
     ORDER BY version DESC LIMIT 1) AS modified_time
```

```sql
SELECT 
    MAX(CASE WHEN title IS NOT NULL THEN title END) AS title,
    MAX(CASE WHEN content IS NOT NULL THEN content END) AS content,
    MAX(modified_time) AS modified_time
FROM tb_note_version
WHERE note_id = ${noteId} 
    AND version <= ${version}
GROUP BY note_id
HAVING MAX(CASE WHEN title IS NOT NULL THEN version END) IS NOT NULL
    AND MAX(CASE WHEN content IS NOT NULL THEN version END) IS NOT NULL;
```

```cpp
LatestNote latestNoteById(string noteId, number version){
    // 其实用Cursor才是合适的
    Cursor<NoteVersion> cursor = "select title, content, modified_time  "+
        " from tb_note_version "+
        " WHERE note_id = ${noteId} AND version" +(version<0? ">" :"<=")+" ${version} "+
        " order by version desc".cursor();
   	LatestNote note;
    while(cursor.hasNext()){
        NoteVersion noteVersion = cursor.next();
        if(note.title==null&&noteVersion.title!=null) 
            note.title = noteVersion.title;
        if(note.content==null&&noteVersion.content!=null) 
            note.content = noteVersion.content;
        if(note.modifiedTime==null&&noteVersion.modifiedTime!=null) 
            note.modifiedTime = noteVersion.modifiedTime;
        if(note.ok()){
            break;
        }
    }
    cursor.close();
}
```

### 依据NoteIDs查询最新的版本s

```cpp
map<string,LatestNote> latestNotesByIds(list<string> noteIds, Range<Date> modifiedTimeRange){
	Cursor<LatestNote> cursor = "SELECT note_id, title, content, modified_time, version " +
             "FROM tb_note_version " +
             "WHERE note_id IN ${noteIds} " +
             // modifiedTimeRange为null 则生成all true
             // 有一边为null, 则设置无穷, 即null边不设限
        	 " And ${modifiedTimeRange.createExp('modified_time')}" 
             "ORDER BY note_id, version DESC".cursor();
    string currentNoteId =  "";
    LatestNote note;
    map<string, LatestNote> result;
    while(cursor.hasNext()){
        NoteVersion version = cursor.next();
        if(currentNoteId!=version.id){
            currentNoteId=version.id;
            result[currentNoteId] = note = new LatestNote();
        }
        if(note.title==null&&noteVersion.title!=null) 
            note.title = noteVersion.title;
        if(note.content==null&&noteVersion.content!=null) 
            note.content = noteVersion.content;
        if(note.modifiedTime==null&&noteVersion.modifiedTime!=null) 
            note.modifiedTime = noteVersion.modifiedTime;
    }
}
```

### 依据NoteIDs查询所有的历史版本

```cpp
list<NoteVersions> findHistoryByNoteId(string noteId){
    return "select * from tb_note_version where note_id = #{note_id} order by version asc".list();
}
```

### 简单插入存储

```cpp
void save(NoteVersion entity){
    "insert into tb_note_version(....) value(${entity})";
}
```

### 提交笔记更新

```cpp
void commitNoteUpdate(string userId, NoteUpdateDto dto){
    number latestVersion = 
        "SELECT MAX(version) as version FROM tb_note_version WHERE note_id = ${dto.noteId}".one();
    Exceptions::requireExist(latestVersion,"不存在笔记的上一个版本, 就不能做更新, 请先创建笔记");
    // 查询dto.noteId和userId是否是writeable
    Exceptions::requireTrue(
        roleManager.queryRoleEntity(userId, dto.noteId).role.writable(),
    	"权限不足, 只读, 不可写",
        403
    );
    NoteVersion version = new(
    	id: generateUUID(),
        version: latestVersion+1,
        noteId: dto.noteId,
        userId: userId,
        comment: dto.comment,
        title: dto.title,
        contnet: dto.contnet,
        modifiedTime: now()
    );
    save(version);
}
```

### 删除高版本的历史

```cpp
void removeVersionsOver(string noteId, number version){
    if(version<0) return;
    "delete from tb_note_version "+
        " where note_id = ${noteId} and version > ${version}"
}
```

## 笔记全方位调度(dispatch)

涉及多方面

- 笔记
- 笔记分类
- 笔记权限
- 笔记版本

### 依据ID查找最新版本的

```cpp
NoteOverviewDto findOverviewById(string userId, string categoryId, string noteId){
    Role role = roleManager.queryRoleByCategory(categoryId, noteId);
    if(role不存在||!role.readable()) throw ServerException(403, ...);
   	CategoryDto category = categoryManager.findById(userId, categoryId);
    if(category不存在) throw ServerException(404, ...);
    Note note = noteManager.findById(noteId);
    Exceptions::requireExist(note, "...");
    LatestNote noteVersion = nodeVersionManager.latestNoteById(noteId, -1);
    string userId = category.userId;
    list<string> tags = tagManager.queryByNote(userId, noteId);
    NoteOverviewDto result = new(
    	id: noteId,
        title: noteVersion.title,
        categoryId: categoryId,
        categoryPath: category.path,
        tags: tags,
        createTime: note.createTime,
        modifiedTime: noteVersion.modifiedTime, 
        reminderTime: note.reminderTime,
        contentPieces: {noteVersion.content.substr(0,OVERVIEW_CONTENT_LEN)}, // 单元素数组
    );
    return result;
}
```

### user和Category查询并封装成Overview

```cpp
list<NoteOverviewDto> searchNotesByCategory(string userId, CategoryDto category){
    list<string> noteIds = roleManager.queryNoteIds(userId, category.id);
    list<Note> notes = noteManager.findByIds(userId, noteIds);
    Exceptions::requireExist(note, "...");
    map<string, LatestNote> noteVersionMap = nodeVersionManager.latestNotesByIds(noteIds, null);
    map<string,list<string>> tagMap = tagManager.queryByNotes(userId, noteIds);
    list<NoteOverviewDto> results;
    for(note:notes){
        results.append(new NoteOverviewDto
            id: note.id,
            title: noteVersionMap[note.id].title,
            categoryId: category.id,
            categoryPath: category.path,
            tags: tagMap[note.id],
            createTime: note.createTime,
            modifiedTime: noteVersionMap[note.id].modifiedTime, 
            reminderTime: note.reminderTime,
            contentPieces: {noteVersionMap[note.id]
                .content.substr(0,OVERVIEW_CONTENT_LEN)}, // 单元素数组
        ));
    }
    return result;
}
```

### 查询分类下的一级笔记概览(多个)

```cpp
list<NoteOverviewDto> searchDirectNotes(string userId, string categoryId){
    CategoryDto category = categoryManager.findById(userId, categoryId);
    Exceptions::requireExist(category, "不存在的分类");
    parentPath = parent.path;
    if(CategoryManager::isChildOrSelf(DEFAULT_CATEGORY.PRIVATE, parentPath)){
        throw ServerException(403, "权限不足, 不得以这个API访问!");
    }
    return warpDto(userId, category);
}
```

### 查询隐私分类下的一级笔记概览

```cpp
list<NoteOverviewDto> searchPrivateNotes(
    string userId PrivateCategorySearchDto dto){
    CategoryDto category = categoryManager.findById(userId, dto.categoryId);
    Exceptions::requireExist(category, "不存在的分类");
    string categoryPath = category.path;
    Exceptions::requireTrue(
        CategoryManager::isChildOrSelf(DEFAULT_CATEGORY_PRIVATE,categoryPath),
        "普通分类, 应当以普通的APi查询!"
    );
    Exceptions::requireTrue(
        userManager.vertifyPrivate(userId,dto.privatePassword),
        "隐私密码错误!", 403
    );
    return warpDto(userId, category);
}
```

### 依据笔记ID查询笔记详细内容

```cpp
NoteDetailDto findDetailById(string userId, string noteId, number version=-1){
    Role role = roleManager.queryRoleByCategory(categoryId, noteId);
    if(role不存在||!role.readable()) throw ServerException(403, ...);
   	CategoryDto category = categoryManager.findById(categoryId);
    if(category不存在) throw ServerException(404, ...);
    Note note = noteManager.findById(noteId);
    Exceptions::requireExist(note, "...");
    LatestNote noteVersion = nodeVersionManager.latestNoteById(noteId, version);
    string userId = category.userId;
    list<string> tags = tagManager.queryByNote(userId, noteId);
    NoteDetailDto result = new(
    	id: noteId,
        categoryId: categoryId,
        role: role,
        type: note.type,
        createTime: note.createTime,
        modifiedTime: noteVersion.modifiedTime, 
        reminderTime: note.reminderTime,
        title: noteVersion.title,
        content: noteVersion.content,
    );
    // 对统计进行计数
    statisticManager.visit(noteId);
    return result;
}
    
    
```

### 依据笔记ID查询创作者们

```cpp
List<ContributorDto> findContributors(string noteId){
    map<string,RoleEntity> roles=  "select category_id, role from tb_role "+
        " where noteId = ${noteId}".list().toMap(RoleEntity::categoryId,r->r);
    string categoryIds = roles.keys().join(",","(",")");
    map<string,string> user_category_ids =  "select user_id,category_id from tb_category "+
         "where note_role.category_id in "+categoryIds;
        .list().toMap(Category::userId,Category::id);
      list<User> users =  "select user_id, phone, nickname from tb_user where id in " + 
        user_category_ids.map(pair::getKey).join(",","(",")");
   return users.map(u->new Contribute(
   		user: UserDto::adapt(u),
        role: roles[user_category_ids[u.id]]
   ));
}
```

合成一个SQL

```sql
SELECT 
    u.id as user_id,
    u.phone,
    u.nickname,
    r.role
FROM tb_user u
INNER JOIN tb_category c ON u.id = c.user_id
INNER JOIN tb_role r ON c.category_id = r.category_id
WHERE r.noteId = ?
```

### 创建新笔记

```cpp
string createNote(string userId, NoteCreateDto dto){
    CategoryDto category = categoryManager.findById(dto.categoryId);
    Exceptions::requireTrue(
        category.userId==userId, 
        "参数不匹配, 添加的目标分类不属于该用户"
    );
    if(dto.reminderTime !=null ){
        if(dto.reminderTime before now()){
        	dto.reminderTime = null; // 制空, 表示不生效
        }else{
            Exceptions::requireTrue(
                category.path is not under private,
                "不允许笔记同时是通知的且私密的"
            );
        }
    }
    Note note = new(
    	id: generateUUID(),
        createTime: now();
        reminderTime: dto.reminderTime,
        type: dto.type,
        deleted: false
    );
    noteManager.save(note);
    NoteVersion firstVersion = new(
    	id: generateUUID(),
        version: 0,
        noteId: note.id,
        userId: userId,
        comment: dto.comment,
        title: dto.title,
        contnet: dto.contnet,
        modifiedTime: note.createTime
    );
    noteVersionManager.save(firstVersion);
    roleManager.insert(dto.categrayId, note.id, Role.Author);
    tagManager.addTags(userId, new TagWriteDto(note.id,dto.tags));
    // 增加分类的计数
    categoryManager.increseCategoryCount(dto.categoryId, 1);
    return note.id;
}
```

### 删除笔记

是创建者还是被分享者有不同逻辑

如果发现笔记不在垃圾桶分类下, 后端也不会检查

记得减少count

- 创建者, 真删除
    - 删除历史记录否?
    - 删除所有有关的分类上的count
- 被分享者
    - 删除fork的记录
    - 删除笔记分类关联
    - 减去分类上的count

```cpp
void deleteNote(string userId, string noteId){
	Role role = roleManager.dispatchDeleteNote(userId, noteId);
	if(role.isAuthor()){
		"update tb_note set deleted = true where note_id = ${noteId} and deleted = false";
	}
}
```

### 依据note ids查询Categories

```cpp
map<string,CategoryDto> findCategories(userId, noteIds, string privatePassword){
    bool privateVisitable = false
    if(!privatePassword){
        privateVisitable = userManager.vertifyPrivatePassword(userId,privatePassword);
    }
    return sql(userId,noteIds,privateVisitable).toMap(ResultSet::note_id,res->new CategoryDto(
    	id: res.category_id,
        path: res.path
    ))
}
```

```sql
select r.note_id as note_id, c.path as path, c.id as category_id
FROM tb_category c
JOIN tb_role r ON r.category_id = c.id
where r.note_id in ${note_id} 
	and (${privateVisitable}||not start_with(c.path, ${PRIVATE_CATEGORY}))
```

## 分享

### 数据库

- UUID
- note_id
- Role
    - 只有创作者可以生成链接, 并决定链接的权限是什么
- token 失效日期 date_time 时间戳

### 数据库2

tb_share_history

- userId 使用token的人
- token

索引在

- 联合主键 user_id token

```cpp
// 调用者确保本函数调用时, token是有效的
void recordShareHistory(string userId, string token){
    // 重复插入就不当一回事
    "insert ignore into tb_share_history(user_id,token) values(${userId},${token})";
}
```

```cpp
// 调用者确保本函数调用时, token是有效的
list<string> queryTokens(string userId){
    // 重复插入就不当一回事
   return "select token from tb_share_history where user_id = ${userId}".list();
}
```

### 发布共享

```cpp
string share(string userId, GenerateTokenDto dto){ // 有效时间长度
    bool privateVisitable = false;
    if(dto.privatePassword==null){
        privateVisitable = userManager.vertify(userId,(dto.privatePassword);
    }
    string noteIds = "select note_id from tb_role r "+
             "JOIN tb_category c where c.id = r.category_id "+
             "where r.note_id = ${noteId} and c.user_id = ${user_id} "+
             "and r.role= ${Role.AUTHOR} "+
             "and (${privateVisitable} or c.path not like '%${PRIVATE_PATH}' )"
    string id = generateUUID();
    datetime expire = datetime::now().after(dto.time);
    "insert into tb_share(id,note_id,role) values(${id},${dto.noteId},${dto.role},${dto.expire})";
    return id;
}
```

### fork 到自己的文档

share

```json
{
    "token": "",
    "noteId":"",
    "role": ""
}
```

```cpp
Share findShare(string token){
    datetime now = datetime::now();
    // 没过期
    return "select id as token,note_id,role from tb_share " +
        "where id=${token} and BEFORE(${now},expire)".one();
}
```

```cpp
NoteOverviewDto fork(string userId, string token){
    Share share = findShare(token); // 如果share不存在, 表示链接无效(过期或本身就无效)
    string authorId = roleManager.findAuthor(share.noteId);
    // 如果author不存在, 链接无效(资源不存在或已删除)
    string categoryId;
    if(authorId==userId){
        // 自己, 不fork
        categoryId = roleManager.queryRoleEntity(userId, share.noteId).categoryId;
    } else{
        string authorCategoryId = roleManager.queryRoleEntity(authorId, noteId).categoryId;
        categoryId = categoryManager.copyCategoryTo(userId, authorCategoryId);
        tagManager.copyTags(userId, authorId, share.noteId);
        roleManager.insert(share.noteId,categoryId,share.role);
        categoryManager.increseCategoryCount(categoryId, 1);
        shareHistoryManager.recordShareHistory(userId,token);
    }
    return noteDispatchManager.findOverviewById(categoryId, share.noteId);
}
```

### 批量fork

很糟糕, 小心不要循环写入

```cpp
list<Share> findShares(list<string> tokens){
    datetime now = datetime::now();
    // 没过期
    return "select id as token,note_id,role from tb_share "+
        " where id in ${tokens} and BEFORE(${now},expire)".list();
}
```

ForkTask

```json
{
    "authorId": "uuid", // 不是userId
    "noteId": "noteId",
    "role": "role",
    "token": "token"
}
```

```cpp
list<ForkTask> exludeSelfThenMap(string userId, list<Share> shares){
    // noteId -> authorId
    map<string,string> authorMap = roleManager.findAuthors(shares.noteIds);
     map<string,string>  shareMap = shares.toMap(Share::noteId,s->s);
    list<ForkTask> result;
    for(e:authorMap){
        if(e.value == userId){
            continue;
        }
        result.append(new ForkTask(
        	auhtorId: e.value,
            noteId: e.noteId,
            role: shareMap[e.noteId],
            token: shareMap[e.noteId]
        ));
    }
    return result;
}
```

```cpp
void forkAll(string userId, list<string> tokens){
    list<Share> shares = findShares(tokens); // 如果share不存在, 表示链接无效(过期或本身就无效)
    // noteId->authorId
    list<ForkTask> tasks = noteManager.exludeSelfThenMap(userId, shares);
    for(task:tasks){
        // 只能循环写了
       string authorCategoryId = roleManager.queryRoleEntity(
           task.authorId, task.noteId).categoryId;
       string categoryId = categoryManager.copyCategoryTo(userId, authorCategoryId);
       tagManager.copyTags(userId, task.authorId, task.noteId);
       roleManager.insert(share.noteId,categoryId,share.role);
       categoryManager.increseCategoryCount(categoryId, 1);
       shareHistoryManager.recordShareHistory(userId,token);
    }
}
```

### 按照noteId批量创建token

规范: 如果role是author, 则无期限

```cpp
list<string> downloadOwnNote(string userId, DownloadDto dto){
    bool privateVisitable = false;
    if(dto.privatePassword==null){
        privateVisitable = userManager.vertify(userId,(dto.privatePassword);
    }
    list<string> noteIds = "select note_id from tb_role r "+
             "JOIN tb_category c where c.id = r.category_id "+
             "where c.user_id = ${user_id} and r.role= ${Role.AUTHOR} "+
             "and (${privateVisitable} or c.path not like '%${PRIVATE_PATH}' )"
    list<string> tokens = repeat(generateUUID, noteIds.size());
    datetime expire = datetime::now().after(dto.time);
    // 生成多个
    "insert into tb_share(id,note_id,role) value(${tokens},${noteIds},${dto.role},${expire})";
    return tokens;
}
```

## 统计点击信息

- 笔记ID
- 日期
- 次数当日点击

访问一次detail, 算一次点击

- 联合索引 笔记ID-日期date
- 创建索引

### 访问

```cpp
void visit(string noteId) {
    "update tb_statistic set visit_count = visit_count + 1 "+
        " where note_id = ${note_id} and date = ${today()}";
}
```

### 查看热门笔记Top10

自己访问量最大的笔记top10, 降序返回

```cpp
list<NoteStatisticDto> top(string userId){
	list<string> noteIds = "select id from tb_note where user_id = ${userId} and deleted = false";
    return "select note_id, sum(visit_count) as visit_count_sum from tb_statistic "+
        " where note_id in ${noteIds} group by note_id order by visit_count_sum desc"+
        " limit 10".list();
}
```

```sql
SELECT 
    s.note_id as note_id,
    SUM(s.visit_count) AS visit_count_sum
FROM tb_statistic s
JOIN tb_note n ON s.note_id = n.id
JOIN tb_role r ON n.id = r.note_id
JOIN tb_category c ON r.category_id = c.id
WHERE c.user_id = ${userId} AND n.deleted = FALSE AND r.role == 'author' -- author?0?暂定
GROUP BY s.note_id
ORDER BY visit_count_sum DESC
LIMIT 10;
```

### 查看近N天的总访问量的统计信息

```cpp
list<NoteDayVisitStatisticDto> latestDay(string userId, number latestDay){
 	list<string> noteIds = sql.list();
    return "select note_id, date, visit_count from tb_statistic "+
        "where note_id in ${note_ids} and date > ${ today() - latestDay }".list()
        .group(Statistic::noteId)
        .map(e->new NoteDayVisitStatisticDto(
    		noteId: e.key,
        	dateRecord: e.values.map(v->new DateRecode(
                date: v.date,
                visitCount: v.count
            )).sort(DateRecode::date, asc);// 索引越大, 日期越接近今天
        ));
}
```

```sql
SELECT 
    s.note_id as note_id,
    SUM(s.visit_count) AS visit_count_sum
FROM tb_statistic s
JOIN tb_note n ON s.note_id = n.id
JOIN tb_role r ON n.id = r.note_id
JOIN tb_category c ON r.category_id = c.id
WHERE c.user_id = ${userId} 
	AND n.deleted = FALSE 
	AND r.role == 'author' -- author?0?暂定
	AND s.date > ${today()-latestDay}
GROUP BY s.note_id
HAVING visit_count_sum > 0;
```

## 搜索

### 依据标签搜索

```cpp
List<NoteOverviewDto> searchNoteSatisfyAllTags(string userId, TagSearchDto dto){
    list<string> noteIds = tagManager.searchNoteSatisfyAllTags(userId, dto.tags); // 满足所有
    string<string,CategoryDto> categoryMap = noteDispatchManager
        .findCategories(userId, noteIds, dto.privatePassword);
    return noteDispatchManager.warpWithCategoryMap(userId, categoryMap);
}
```

### 复杂搜索(自定义目标字段)

管他这那的, 直接到内存中查询!

```cpp
list<NoteOverviewDto> basicFilter(
    string userId, string privatePassword, Range<Date> createTimeRange, 
    bool isReminderNote, Range<DateTime> reminderTimeRange){
    bool privateVisitable = false;
    if(privatePassword!=null){
        privateVisitable = userManager.vertifyPrivatePassword(userId,privatePassword)
    }
    if(isReminderNote!=null&&isReminderNote){
        // all true
        // reminderTimeRange 必须不是 null;
        Exceptions::requestExist(
            reminderTimeRange, "既然指定了isReminderNote, 就需要指定reminderTimeRange", 406);
    }
    // 如果某个range为空, 则生成 expression 为 true 表示不对这个字段感兴趣
    return sql(
        userId, privateVisitable, isReminderNote, createTimeRange, reminderTimeRange
    );/*见下方*/
}
```

```sql
select 
	n.id note_id, c.id category_id, c.path path, 
	n.create_time as create_time, n.reminderTime as reminderTime
from tb_category c
	JOIN tb_role r ON c.id = r.category_id
	JOIN tb_note n on n.id = r.note_id
where c.user_id = ${user_id}
	and (${privateVisitable} or not c.path like '${PRIVATE_PATH}%') -- 如果不能访问私密, 过滤
	and ${createTimeRange.createExp('n.createTime')} -- 构建表达式, 检查参数正确性
	and  (
        ${isReminderNote == null} 
        or 
        ${!isReminderNote} and n.reminderTime is null
        or
        ${isReminderNote} and n.reminderTime is not null 
       		and ${reminderTimeRange.createExp('n.reminderTime')}
    )
```

```cpp
list<NoteOverviewDto> fillVersion(
    list<NoteOverviewDto> src, string word, Range<Date> modifiedTimeRange){
	if(word==null&&modifiedTimeRange==null){
        return src;
    }
    // 否则, 需要查出来, 然后再内存做过滤了!
    map<string, NoteOverviewDto> srcMap = src.toMap(NoteOverviewDto::noteId,v->v);
    map<string, LatestNote> versions = noteVersionManager.latestNotesByIds(
        srcMap.keys(), modifiedTimeRange
    );
    list<NoteOverviewDto> result;
    for(id: versions.keys()){
        LatestNote version = versions[id];
        NoteOverviewDto src = srcMap[id];
        src.setModifiedDate(version.modifiedTime);
        src.setTitle(version.title);
        // src.path, version.title, src.tags, version.content
        if(match(version.content,word)){
            list<string> pieces = split(version.content, word);
            // version.content 中定位word位置, 然后word往前走M个字符, word往后走N个字符
            // 共同形成上下文碎片
            src.setContentPieces(pieces);
        }else {
            // 单成员数组, 就是content前面一部分, 作为概览
            src.setContentPieces({content.substr(0, OVERVIEW_CONTENT_LEN/*未定*/)});
        }
        if(match(src.path, word)){
            result.add(src);
            continue;
        }
        if(match(version.title, word)){
            result.add(src);
            continue;
        }
        if(src.tags.map(tag->match(tag,word)).existTrue()){
            result.add(src);
            continue;
        }
    }
    return result;
}
```

```cpp
list<NoteOverviewDto> complexSearch(string userId, SearchDto dto){
    // category, time, note_id
    list<NoteOverviewDto> noteOverviews = basicFilter(
        userId, dto.privatePassword, 
        dto.createTimeRange, dto.isReminderNote, dto.reminderTimeRange
    );
    // on version
    noteOverviews = fillVersion(
        noteOverviews, dto.search, dto.modifiedTimeRange
    );
    // sortList 构建 Comparator
    Comparator<NoteOverviewDto> comparator = dto.sortList.toComparator();
    // 最终排序在内存中执行!
    return sort(noteOverviews, comparator);
}
```

## 通知与日历

通知是笔记的一种变体

### 查询当前及之后的所有通知

```cpp
list<NoteOverviewDto> reminderAfterNow(string userId){
    return onReminderTimeRange(
        userId, now(), null // 下限是现在, 上限是无
    );
}
```

### 查询日期范围内的所有通知

```cpp
list<NoteOverviewDto> onReminderTimeRange(string userId, number after, number before){
    list<NoteOverviewDto> temp =  searchManageer.basicFilter(
        userId, null, null, true,Range.of(after, before) // 时间戳, 单位s 
    );
    return searchManageer.fillVersion(temp, null,null);
}
```

### 查询未来二十四小时内的所有通知

```cpp
list<NoteOverviewDto> reminderIn24H(string userId){
    return onReminderTimeRange(
        userId, now(), now().afterHour(24) // 下限是现在, 上限是24h之后
    );
}
```

## 历史记录

### 依据笔记ID查询该笔记上的历史记录(概览)

```cpp
list<HistoryOverviewDto> searchHistory(string userId, string noteId){
    // 查询
    RoleEntity roleEntity = roleManager.queryRoleEntity(userId, noteId);
    Exceptions::requireExist(roleEntity, "无权限访问这个笔记的历史记录", 403);
    List<NoteVersion> noteVersions = noteVersionManager.findHistoryByNoteId(noteId);
    return noteVersions.map(HistoryOverviewDto::adapt);
}
```

### 依据历史ID查看XX历史记录上笔记的样子

```cpp
NoteDetailDto searchHistory(string userId, string noteId, number version){
    return noteDispatchManager.findDetailById(userId, noteId, version);
}
```

### 将笔记返回到XX历史记录上

退回历史

删除掉更高版本的历史

```cpp
NoteDetailDto backToHistory(string userId, string noteId, number version){
    Role role = roleManager.queryRoleByCategory(categoryId, noteId);
    if(role不存在||!role.author()) throw ServerException(403, ...);// 只有作者可以回退版本
    noteVersionManager.removeVersionsOver(noteId, version);
    return noteDispatchManager.findDetailById(userId, noteId,version);
}
```


