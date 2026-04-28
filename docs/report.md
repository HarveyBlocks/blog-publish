|   项目    |    内容     |
|:-------:|:---------:|
| **院 系** | 计算机与大数据学院 |
| **专 业** |   软件工程    |
| **年 级** |   2023级   |
| **学 号** | 102300323 |
| **姓 名** |    施涵     |

**日期：** 2026 年 1 月 12 日

# 一、 项目概况

> 本系统使用的 icon 库需要**较好**的网络环境, 否则无法加载
>
> 本系统建议使用 PHP 8.4.0



## 1.1 项目简介

本次实践课题为“笔记管理系统”，是一个用于管理个人笔记的全栈工具。系统实现了笔记的分类管理、Markdown
与富文本编辑、多条件搜索以及访问量统计。项目采用前后端分离的结构：后端使用 PHP 8 和 SQLite 3 处理数据请求；前端使用原生
JavaScript 编写，通过一套自定义的数据管理代码来处理页面交互。

## 1.2 使用的技术和工具

### 1.2.1 前端技术

* **编程语言**：原生 JavaScript (ES6+)，使用 Fetch API 与后端通信，编写了一些通用的 DOM 操作函数。
* **数据管理**：在 `store.js` 中编写代码来统一管理全局数据，当数据变化时通知页面上的相关部分进行更新。
* **路由处理**：利用浏览器地址栏的 `location.hash` 来控制不同页面的切换和访问限制。
* **样式编写**：使用 CSS 的 Flexbox 和 Grid 布局，通过修改 HTML 元素的 Class 来改变外观，并提供了几套不同的配色方案。

### 1.2.2 后端技术

* **编程语言**：PHP 8.0+，代码结构上将业务处理逻辑（Managers 层）与接口响应分开。
* **数据存储**：使用 SQLite 3 数据库，将数据保存在单个文件中。使用 PDO 预处理语句来防止 SQL 注入攻击。

### 1.2.3 外部库

* **Remix Icon**：用于显示页面上的各类图标(**网络信号不好将导致无法加载**)。
* **Chart.js**：用于将笔记的访问记录生成图表。
* **Marked.js**：用于将用户编写的 Markdown 文本转换为网页显示的 HTML。

## 1.3 主要功能

### 1.3.1 多条件搜索

用户可以根据标题、正文内容或标签来查找笔记，也可以按照创建日期、修改日期、提醒状态以及所属分类进行筛选。

### 1.3.2 两种编辑模式

编辑器提供 Markdown 源码/预览模式和富文本编辑模式。在用户离开未保存的笔记时，程序会检测内容变化并弹出提醒。

### 1.3.3 分类层级管理

用户可以将笔记在不同分类之间拖动。分类可以互相嵌套，形成多层级的树状结构。

### 1.3.4 配色切换

系统内置了几套配色方案（如白色、黑色、黄色）。用户切换配色时，程序会改变网页根元素的类名，从而应用不同的 CSS 变量。

### 1.3.5 笔记导出与分享

用户可以将笔记保存为 Markdown 文件或 HTML 文件。系统也可以生成一个访问令牌，让其他用户查看特定的笔记。

### 1.3.6 删除恢复与历史记录

删除的笔记会进入回收站，用户可以随时将其恢复。每次保存笔记时，系统都会记录一份当时的内容，方便用户查看之前的修改版本。

### 1.3.7 私密分类加密

用户可以为特定的分类设置密码。在查看这些分类时，程序会要求输入密码，验证通过后才能看到其中的笔记内容。

# 二、 系统基础功能的设计与实现

## 2.1 数据库设计与持久化

### 2.1.1 数据库表结构

系统基于 SQLite 数据库构建，设计了 9 张核心表。各表通过主外键及复合索引实现关联。

#### 用户信息 (`tb_user`)

| 字段               | 类型            | 描述            |
|:-----------------|:--------------|:--------------|
| id               | TEXT (PK)     | 用户的唯一编号（UUID） |
| phone            | TEXT (UNIQUE) | 手机号，唯一登录凭证    |
| nickname         | TEXT          | 用户展示名         |
| password         | TEXT          | 登录密码          |
| private_password | TEXT (NULL)   | 私密分类的二级访问密码   |

该表支持用户的注册与登录鉴权。`private_password`
字段为私密分类提供了独立的二级校验机制，通过 `UserManager::verifyPrivatePassword` 方法实现“登录态”与“私密态”的安全隔离。

#### 笔记分类 (`tb_category`)

| 字段      | 类型        | 描述                      |
|:--------|:----------|:------------------------|
| id      | TEXT (PK) | 分类唯一编号                  |
| user_id | TEXT      | 归属用户                    |
| path    | TEXT      | 完整层级路径（如 `/工作/项目/2026`） |
| count   | INTEGER   | 分类下的笔记实时计数缓存            |
| deleted | INTEGER   | 逻辑删除标记                  |

采用基于路径（Path）的层级化存储方案，支持无限极分类嵌套。`CategoryManager::isPrivateOrDescendant`
通过路径前缀匹配实现私密性判定，避免了复杂的递归查询；`CategoryManager::increaseCategoryCount` 维护 `count`
字段作为计数快照，显著提升了分类树加载时的统计性能。

#### 笔记基本信息 (`tb_note`)

| 字段            | 类型             | 描述                        |
|:--------------|:---------------|:--------------------------|
| id            | TEXT (PK)      | 笔记唯一编号                    |
| create_time   | INTEGER        | 创建时间戳（秒）                  |
| reminder_time | INTEGER (NULL) | 定时提醒时间戳                   |
| type          | INTEGER        | 笔记格式（0: Markdown, 1: 富文本） |
| deleted       | INTEGER        | 逻辑删除标记                    |

作为笔记的元数据中心，解耦了基础属性与具体内容。`DispatchManager::createNote`
初始化笔记元数据，`NoteManager::setReminderTime` 独立维护提醒时间。`reminder_time` 使用 Unix
时间戳存储，便于 `CalendarManager` 执行高效的时间范围检索。

#### 笔记内容与版本 (`tb_note_version`)

| 字段            | 类型          | 描述        |
|:--------------|:------------|:----------|
| id            | TEXT (PK)   | 版本流水号     |
| note_id       | TEXT        | 关联笔记 ID   |
| version       | INTEGER     | 递增版本号     |
| user_id       | TEXT        | 修改者 ID    |
| comment       | TEXT (NULL) | 修改备注      |
| title         | TEXT        | 该版本标题快照   |
| content       | TEXT        | 该版本正文内容快照 |
| modified_time | INTEGER     | 修改时间      |

实现全量快照式版本控制。每次更新笔记时，`NoteVersionManager::save`
都会保存完整的标题与内容快照。这种设计牺牲了部分存储空间以换取极高的回溯效率，使得 `HistoryManager` 能够瞬间完成历史版本的查询与一键回退。

#### 权限关联 (`tb_role`)

| 字段          | 类型        | 描述                        |
|:------------|:----------|:--------------------------|
| note_id     | TEXT (PK) | 笔记编号                      |
| category_id | TEXT (PK) | 分类编号                      |
| role        | INTEGER   | 权限等级（0: 作者, 1: 只读, 2: 可写） |

建立“分类-笔记”的关联权限矩阵。`RoleManager::queryRoleByCategory`
在访问笔记时校验用户权限。通过将角色绑定到分类路径，系统实现了灵活的细粒度访问控制，支持在 `DispatchManager` 中进行读写权限的实时判定。

#### 笔记标签 (`tb_tag`)

| 字段      | 类型        | 描述    |
|:--------|:----------|:------|
| user_id | TEXT (PK) | 用户 ID |
| note_id | TEXT (PK) | 笔记 ID |
| tag     | TEXT (PK) | 标签内容  |

扁平化的标签聚合系统。通过联合主键确保标签在单篇笔记下的唯一性。`TagManager::batchCopyTags`
支持在笔记转存（Fork）或移动时批量迁移标签，优化了数据分发场景下的处理性能。

#### 分享管理 (`tb_share`)

| 字段      | 类型             | 描述           |
|:--------|:---------------|:-------------|
| id      | TEXT (PK)      | 访问令牌 (Token) |
| note_id | TEXT           | 关联笔记 ID      |
| role    | INTEGER        | 分享赋予的权限等级    |
| expire  | INTEGER (NULL) | 过期时间戳        |

基于令牌（Token）的非对称资源共享机制。`ShareManager::createShare` 生成具有时效性的 UUID
令牌，允许外部通过 `ShareManager::findShare` 在有效时间内受限访问特定笔记，实现了安全的数据分发。

#### 分享访问记录 (`tb_share_history`)

| 字段          | 类型        | 描述     |
|:------------|:----------|:-------|
| user_id     | TEXT (PK) | 访问者 ID |
| token       | TEXT (PK) | 分享令牌   |
| create_time | TEXT (PK) | 访问时间   |

记录分享资源的流转日志。当用户通过分享链接进行转存（Fork）时，`ShareManager::fork` 会调用 `ShareHistoryManager::record`
记录行为，从而在数据库层面追踪资源的传播路径。

#### 访问统计 (`tb_statistic`)

| 字段          | 类型        | 描述                  |
|:------------|:----------|:--------------------|
| note_id     | TEXT (PK) | 笔记编号                |
| date        | TEXT (PK) | 日期（格式 `YYYY-MM-DD`） |
| visit_count | INTEGER   | 当日访问累计次数            |

时间序列访问统计。`StatisticManager::visit` 利用复合主键按天聚合笔记访问量，为 `StatisticManager::latestDay`
提供结构化数据支持，直接驱动前端的趋势分析图表。

### 2.1.2 页面数据管理与本地存储

系统采用自定义的订阅-发布模式（Observer Pattern）进行状态管理，核心逻辑封装在 `store.js` 中。

* **状态同步**：利用 `Set` 集合维护监听器列表。当 `user`、`selectedCategoryId` 或 `selectedNoteId`
  等全局状态改变时，通过调用 `notify()` 方法触发所有已订阅组件的重新渲染。
* **本地存储**：`localStorage` 用于持久化非敏感的用户偏好设置。目前主要用于存储 `theme`（主题风格）和 `app_locale`
  （语言设置），确保用户在刷新页面或重新打开浏览器后，应用仍能保持之前的视觉风格与语言环境。用户信息（`user`
  ）则在登录后保存在内存状态机中，以保证会话安全。

## 2.2 界面布局与显示逻辑

### 2.2.1 界面分栏与宽度调整

界面使用 **CSS Grid** 分为三栏。用户可以通过鼠标拖拽分栏线来改变左侧分类栏和中间列表栏的宽度：

* **布局定义**：左栏 `CategoryPanel` 和中栏 `NoteList` 的宽度由 CSS 变量 `--col-left` 和 `--col-middle` 控制。分栏线为 1px
  宽的实线，通过左右背景色差（`#f8f9fa` 与 `#ffffff`）来区分区域。
* **拖拽实现**：在 `HomeView.js` 中，分栏边界处有 8px 宽的感应区域。
    1. **点击判定**：当用户在感应区内按下鼠标（`mousedown`）时，程序记录起始坐标。
    2. **跟随移动**：鼠标移动（`mousemove`）时计算偏移量，实时更新 CSS 变量。
    3. **宽度限制**：在 `DynamicStyles.js` 中设置了最小宽度限制，左栏不小于 180px，中栏不小于 240px，防止分栏过窄导致内容无法显示。
    4. **操作反馈**：拖拽时，鼠标指针会变为左右双箭头（`col-resize`），并暂时禁止页面文字选中，确保拖拽过程不干扰其他内容。

### 2.2.2 笔记卡片与弹出菜单的显示

* **卡片排版**：每张笔记卡片内部使用垂直布局。标题文字过长时会自动显示为省略号；底部排列修改时间和标签，分别靠左和靠右对齐。
* **弹出菜单位置计算**：`Popover.js` 负责计算菜单显示在屏幕上的具体位置：
    1. **获取基准**：通过 `getBoundingClientRect()` 获取触发按钮的位置。
    2. **垂直对齐**：菜单显示在按钮下方 5px 处。
    3. **左右自适应**：如果按钮靠近屏幕右边缘（距离右侧不足 200px），菜单会自动向左展开，防止超出屏幕边界。

### 2.2.3 数据变更与组件通知

`store.js` 负责管理全局数据并在数据变化时通知相关组件：

* **保存通知函数**：组件可以通过 `subscribe` 将自己的更新函数放入一个 `Set` 集合中。
* **触发更新**：当 `selectedNoteId` 等数据发生变化时，程序遍历 `Set` 集合并执行其中的函数，让各组件根据新数据重新渲染。
* **自动清理**：在组件不再需要监听时，会从集合中移除对应的函数，避免占用多余内存。

## 2.3 业务功能细节描述

### 2.3.1 登录与注册

登录与注册功能通过 `LoginView.js` 和 `RegisterView.js` 实现前端交互，其核心逻辑依赖于 `userApi`
提供的身份验证接口。在登录流程中，程序通过 `LoginView.js` 捕获用户输入的手机号与密码，并将其封装为数据传输对象发送至后端。

```javascript
// LoginView.js 核心登录触发逻辑
btnLogin.onclick = async () => {
    const ph = phone.value.trim();
    const pw = password.value;
    try {
        const dto = {phone: ph, password: pw};
        const r = await userApi.login(dto);
        setUser({nickname: r.nickname}); // 更新全局状态
        await navigate('#/home'); // 路由跳转
    } catch (e) {
        error.textContent = e.message || TEXTS.loginFailed;
        error.classList.remove('hidden');
    }
};
```

身份验证成功后，后端返回的用户信息被存储在 `store.js` 定义的状态机中。随后路由模块通过修改页面 Hash 地址实现页面切换，登录页面的
DOM 节点会被完全卸载。为了提升用户体验，密码输入框集成了可见性切换功能，通过修改输入框的 `type` 属性在 `password` 与 `text`
之间切换。

### 2.3.2 用户中心

用户中心模块由 `UserView.js` 驱动，采用状态机模式在查看模式与编辑模式之间切换。初始加载时，程序调用 `userApi.self()`
获取最新的用户信息并渲染。在查看模式下，系统显示用户的昵称与手机号，并提供统计图表入口与注销按钮。

```javascript
// UserView.js 个人信息更新逻辑
btnSave.onclick = async () => {
    await userApi.update({
        id: info.id,
        nickname: nickField.input.value.trim() || null,
        phone: phoneField.input.value.trim() || null,
        password: pwdField.input.value || null,
        privatePassword: privateField.input.value || null,
    });
    info = await userApi.self(); // 重新拉取数据
    isEditing = false;
    render(); // 重新渲染视图
};
```

数据流遵循“获取-修改-提交-重载”的闭环逻辑。用户提交修改后，`userApi.update`
会将变更字段发送至服务器。操作完成后，视图会自动重新拉取数据以确保界面显示与服务端状态保持一致。

### 2.3.3 访问统计

访问统计功能在 `StatsView.js` 中实现，利用 `statisticApi` 获取多维度的笔记访问记录。系统通过并发请求获取 Top 10 热门笔记以及
7 天、30 天、90 天和一年的访问趋势数据。

```javascript
// StatsView.js 并发数据获取逻辑
const [topData, data7, monthData, data90, data365] = await Promise.all([
    statisticApi.top(),
    statisticApi.visitedByDate(7),
    statisticApi.visitedByDate(30),
    statisticApi.visitedByDate(90),
    statisticApi.visitedByDate(365)
]);
```

获取到的原始数据经过分类计数与格式化处理，被转换为 `Chart.js`
能够识别的坐标数据。系统通过计算得出总访问量、日均访问量及峰值数据，并以数据卡片的形式直观展示。图表组件具备响应式特性，能够根据容器容器尺寸动态调整。

### 2.3.4 分类管理

分类管理采用树状路径结构，通过 `CategoryPanel.js` 进行渲染和交互控制。每个分类项通过 `Item.js` 构建，记录其唯一的 ID
和完整路径。当用户点击分类时，系统会根据路径深度加载其直接子分类。

```javascript
// Item.js 私密分类访问逻辑
const enterCategory = async (pwd = null) => {
    if (pwd) privatePasswordCache.set(c.id, pwd); // 缓存密码
    await load(c.id); // 加载子分类
    setCategory(c.id); // 更新当前选中的分类 ID
    window.dispatchEvent(new CustomEvent('CategorySelected', {
        detail: pwd ? {...c, privatePassword: pwd} : c
    }));
};
```

对于私密分类，系统引入了密码校验机制。如果分类路径以私密标识开头，程序会弹出密码输入框。验证通过后的密码保存在运行内存的 `privatePasswordCache`
中，确保会话期间无需重复验证，同时在页面刷新后自动失效以保护隐私。

### 2.3.5 笔记列表

笔记列表组件 `NoteList.js` 负责展示当前选中分类或搜索结果下的笔记集合。它通过监听全局事件动态更新内容。列表支持普通模式和日历模式，前者按顺序渲染笔记卡片，后者则根据笔记的日期属性进行分组显示。

```javascript
// NoteList.js 笔记卡片渲染与交互绑定
list.forEach((n) => {
    const card = NoteCard(n, buildCardOpt('category'), {
        onSelect: (note) => {
            setNote(note.id);
            window.dispatchEvent(new CustomEvent('NoteSelected', {detail: note}));
        },
        // ... 其他操作处理函数
    });
    grid.append(card.target);
});
```

当用户执行切换分类或发起搜索操作时，列表会清空旧的 DOM 节点并重新触发数据填充。笔记卡片 `NoteCard.js`
实现了拖拽接口，允许用户通过拖放操作快速更改笔记所属的分类，操作完成后会触发分类更新 API 并刷新视图。

### 2.3.6 日历查询

日历查询功能由 `CalendarLoader.js` 提供底层支持，通过计算当前月份的时间范围来筛选笔记。该功能分为创建日期查询和提醒日期查询两种模式，满足用户在时间维度上的检索需求。

```javascript
// CalendarLoader.js 月度范围数据加载
export async function loadCalendarData(mode, {renderList, setFilterVisible}) {
    const r = monthRange(); // 获取当月起止时间戳
    if (mode === 'calendar-reminder') {
        const list = await notificationApi.afterToday();
        renderList(Array.isArray(list) ? list : []);
    } else if (mode === 'calendar-create') {
        const list = await searchApi.complex({
            createDateRange: {start: r.startDateStr, end: r.endDateStr}
        });
        renderList(Array.isArray(list) ? list : []);
    }
}
```

在提醒模式下，系统会拉取当前时间之后的所有提醒任务，并允许用户通过过滤器进一步细化时间范围。创建模式则利用高级搜索接口，指定创建时间范围在当前月份内，从而实现对历史笔记的月度回顾。

### 2.3.7 笔记编辑与保存

笔记编辑模块 `NoteDetail.js` 提供了 Markdown 和富文本两种编辑模式。系统通过 `originalContent`
变量记录笔记打开时的初始内容，并在编辑过程中通过 `input` 事件实时比对当前内容，维护 `dirty`（脏数据）标记。

```javascript
// NoteDetail.js 脏数据检测逻辑
function updateDirty() {
    const contentNow = currentNote && currentNote.type === NoteType.MARKDOWN ? 
                      text.value : preview.innerHTML;
    dirty = !!currentNote && contentNow !== originalContent;
}
```

为了防止数据丢失，系统在切换笔记、切换分类或失去焦点时会检测 `dirty`
状态。如果检测到未保存的变更，程序将通过 `SavePrompt.js`
弹出对话框提示用户。用户确认保存后，系统会收集当前内容及更新说明，调用 `noteApi.update` 提交至后端。

### 2.3.8 顶部工具栏

顶部工具栏 `Topbar.js`
集成了应用的主要导航与全局操作。它包含全局搜索框、主题切换器、语言选择器以及导入导出功能。工具栏通过 `Popover.js`
实现下拉菜单效果，减少界面空间的占用。

```javascript
// Topbar.js 导出功能集成
btnExport.onclick = () => {
    const items = [
        {
            label: TEXTS.exportCurrentMd,
            onClick: () => window.dispatchEvent(new CustomEvent('ExportRequest', {detail: 'MD'}))
        },
        {
            label: TEXTS.exportCurrentHtml,
            onClick: () => window.dispatchEvent(new CustomEvent('ExportRequest', {detail: 'HTML'}))
        }
    ];
    new Popover(btnExport, items).show();
};
```

导出操作通过发布/订阅模式实现，点击按钮后发送 `ExportRequest` 事件，由 `NoteDetail.js` 中的处理模块根据当前编辑器内容生成对应格式的文件并触发浏览器下载流程。

### 2.3.9 搜索与过滤

搜索系统通过 `searchApi.complex` 支持多条件组合查询. 用户可以在搜索设置面板 `SearchSettingsPanel.js`
中指定标签、分类关键字、创建/修改日期范围以及提醒状态。

```javascript
// SearchSettingsPanel.js 搜索配置收集
const settings = {
    tags: tagsList.length ? tagsList.slice() : null,
    categoryContains: categoryInput.value.trim() || null,
    createDateRange: (createStart.value || createEnd.value) ? {
        start: createStart.value || null,
        end: createEnd.value || null
    } : null,
    reminder: remSel.value || null
};
setSearchSettings(settings); // 更新全局搜索配置
```

在执行搜索时，程序会将文本关键词与高级过滤参数合并发送至后端。为了优化网络开销，搜索输入框采用了缓冲机制，确保在用户停止输入后的短时间内才发起请求.
搜索结果通过 `SearchResult` 事件通知列表组件进行重新渲染。

### 2.3.10 对话框

对话框组件 `Modal.js` 采用原生 DOM API 构建，提供了一个标准的模态交互容器。它通过全屏半透明遮罩层隔离用户操作，确保用户在处理关键任务时的专注度。

```javascript
// Modal.js 结构定义
constructor(title) {
    this.backdrop = el('div', ['modal-backdrop', 'hidden']);
    this.modal = el('div', ['modal']);
    this.body = el('div', ['modal-body']);
    this.okBtn = button(TEXTS.ok, ['btn-primary']);
    // ... 组装逻辑
}
```

组件支持通过 `setContent` 方法动态注入任意 DOM 节点，这使得它能够灵活承载各种业务表单，如新建笔记、重命名分类、设置密码等。对话框的显示与隐藏伴随着
CSS 动画，并在卸载时自动清理 DOM 节点以释放内存。

### 2.3.11 菜单弹出层

菜单弹出层 `Popover.js` 用于实现轻量级的浮动菜单。它利用 `getBoundingClientRect`
精确计算触发按钮的位置，并根据屏幕剩余空间自动调整弹出方向，防止菜单超出视口范围。

```javascript
// Popover.js 位置计算逻辑
const rect = this.target.getBoundingClientRect();
const updates = {top: rect.bottom + window.scrollY + 5};
if (rect.left + 200 > window.innerWidth) {
    this.element.classList.add('popover-anchor-right');
    updates.right = window.innerWidth - rect.right;
} else {
    updates.left = rect.left + window.scrollX;
}
```

弹出层支持渲染自定义列表或原生节点。当用户点击菜单项时，程序在执行对应的回调逻辑后会自动关闭弹出层并销毁相关 DOM
结构，确保界面的简洁与高效。

### 2.3.12 气泡提示 (Toast)

气泡提示 `Toast.js`
是一种非侵入式的反馈组件，用于显示操作结果（如“保存成功”、“登录失败”）。它通过全局唯一的容器管理提示项，支持 `success`、`error`
和 `info` 三种状态类型。

```javascript
// Toast.js 自动移除逻辑
setTimeout(() => {
    t.classList.add('closing'); // 触发淡出动画
    setTimeout(() => t.remove(), 300); // 彻底从 DOM 移除
}, 3000);
```

每条提示在显示 3 秒后会自动触发淡出动画并从 DOM 中移除。这种机制能够及时向用户反馈系统状态，而无需用户手动确认，极大地提升了系统的流畅感。

### 2.3.13 通知框 (Notification) 的批处理优化

通知组件 `Notification.js` 针对高并发提醒场景进行了性能优化。为了避免大量通知同时渲染导致的 UI 阻塞，系统引入了异步批处理队列机制。

```javascript
// Notification.js 批处理渲染逻辑
function processBatch() {
    if (pendingNotifications.length === 0) return;
    const fragment = document.createDocumentFragment();
    const batch = pendingNotifications.splice(0, 50); // 每帧最多处理50条
    batch.forEach(({n, options}) => {
        fragment.appendChild(n);
        // ... 计时器设置逻辑
    });
    container.prepend(fragment);
    if (pendingNotifications.length > 0) {
        requestAnimationFrame(processBatch); // 下一帧继续处理
    }
}
```

系统利用 `requestAnimationFrame`
将渲染任务分散到多个帧中执行，每帧仅处理预设上限的通知数量。这种策略确保了即使在成百上千条提醒同时到达时，用户界面依然能够保持响应。此外，通知项还支持“稍后提醒”功能，通过重新入队实现提醒任务的再次调度。

## 2.4 功能实现细节

### 2.4.1 拖拽式目录移动

系统实现了基于路径编码的分类管理方案，支持通过拖拽操作快速调整笔记分类或目录层级。

在前端实现上，Item.js 组件利用 HTML5 Drag and Drop API 捕获拖拽行为。当用户将笔记或分类拖放到目标分类项时，触发 `drop`
事件并调用后端移动接口：

```javascript
// Item.js 中的拖拽释放逻辑
item.addEventListener('drop', async (e) => {
    const noteId = e.dataTransfer.getData('text/note');
    if (noteId) {
        // 移动笔记到新分类
        await noteApi.updateCategory({noteId, categoryId: c.id});
        window.dispatchEvent(new CustomEvent('CategorySelected', {detail: c}));
        return;
    }
    const dragCatId = e.dataTransfer.getData('text/category');
    if (dragCatId && dragCatId !== c.id) {
        // 移动分类（改变父子关系）
        await categoryApi.move({categoryId: dragCatId, targetParentId: c.id});
        window.dispatchEvent(new CustomEvent('ReloadCategory', {detail: {id: currentId}}));
    }
});
```

后端由 CategoryManager.php 处理层级更新逻辑。系统采用“路径递归更新”策略，通过 `moveCategory`
方法同步更新移动分类及其所有子项的物理路径，并利用 `updateSubtreePaths` 确保层级一致性：

```php
// CategoryManager.php 中的路径移动逻辑
public function moveCategory(string $userId, array $dto): void {
    $categoryId = $dto["categoryId"] ?? null;
    $targetParentId = $dto["targetParentId"] ?? null;
    $old = $this->findById($userId, $categoryId);
    $oldPath = $old["path"];
    $targetParentPath = "/";
    if ($targetParentId !== null) {
        $targetParent = $this->findById($userId, $targetParentId);
        $targetParentPath = $targetParent["path"];
    }
    $last = strrpos($oldPath, "/");
    $name = $last === false ? $oldPath : substr($oldPath, $last);
    $newPath = $this->normalizePath($targetParentPath . $name);
    $this->updateSubtreePaths($userId, $oldPath, $newPath);
}
```

### 2.4.2 笔记快速创建

系统提供了轻量级的笔记创建流程，用户只需输入标题即可在当前分类下生成新笔记。

前端 AddNoteModal.js 封装了创建模态框，支持设置标题、笔记类型（Markdown/富文本）及标签：

```javascript
// AddNoteModal.js 提交创建逻辑
m.onOk(async () => {
    const title = inputTitle.value.trim();
    if (!title) return;
    await noteApi.create({
        title,
        categoryId: store.selectedCategoryId || store.noCategoryId,
        type: typeSel.value,
        tags: tagsList.slice(),
        comment: TEXTS.createNoteComment,
        reminderTime: null,
        content: ''
    });
    m.hide();
    if (onCreated) await onCreated();
});
```

后端通过 DispatchManager.php 的 `createNote` 方法协调多个管理器完成原子化创建：

1. 调用 NoteManager.php 存储笔记基础元数据。
2. 调用 NoteVersionManager.php 创建版本号为 0 的初始内容快照。
3. 调用 RoleManager.php 为当前用户赋予该笔记的 AUTHOR 权限。

```php
// DispatchManager.php 统一创建入口
public function createNote(string $userId, array $dto): string {
    $noteId = UUID::generate();
    // 1. 保存基础信息
    $this->noteManager->save(['id' => $noteId, 'createTime' => time(), 'type' => $typeEnum, ...]);
    // 2. 创建初始版本（v0）
    $this->noteVersionManager->save(['id' => UUID::generate(), 'version' => 0, 'noteId' => $noteId, 'userId' => $userId, ...]);
    // 3. 绑定作者权限
    $this->roleManager->upsert($noteId, $categoryId, Role::AUTHOR);
    return $noteId;
}
```

### 2.4.3 编辑与保存

系统采用“全量快照”式的版本控制机制，每次保存操作都会生成一个新的内容版本。

前端 NoteDetail.js 在用户点击保存时，会触发保存逻辑并要求输入修改说明。

后端 NoteVersionManager.php 的 `commitNoteUpdate` 方法负责执行具体的提交流程。它首先校验用户权限，随后查询当前笔记的最高版本号并递增插入新记录：

```php
// NoteVersionManager.php 提交新版本逻辑
public function commitNoteUpdate(string $userId, array $dto): void {
    $entity = $this->roleManager->queryRoleEntity($userId, $noteId);
    $role = $entity["role"];
    Exceptions::requireTrue($role === Role::AUTHOR || $role === Role::WRITE, "权限不足", 403);
    $latestStmt = $this->pdo->prepare("SELECT MAX(version) AS v FROM tb_note_version WHERE note_id = :note_id");
    $latestStmt->execute(["note_id" => $noteId]);
    $version = ((int)$latestStmt->fetch(PDO::FETCH_ASSOC)["v"]) + 1;
    $stmt = $this->pdo->prepare("INSERT INTO tb_note_version(id, version, note_id, user_id, comment, title, content, modified_time) VALUES(...)");
    $stmt->execute([...]);
}
```

### 2.4.4 全文搜索实现

系统构建了结合 SQL 预过滤与 PHP 内存匹配的混合搜索方案。

在 Topbar.js 组件中，搜索请求被发送到后端 SearchManager.php：

```javascript
// Topbar.js 触发搜索逻辑
btnSearch.onclick = async () => {
    const kw = (input.value || '').trim();
    const dto = { search: kw || null, ...store.searchSettings };
    const list = await searchApi.complex(dto);
    window.dispatchEvent(new CustomEvent('SearchResult', {detail: list}));
};
```

后端 `complexSearch` 方法（由 SearchManager.php 实现）分步处理：

1. **基础过滤 (`basicFilter`)**：通过 SQL 联表查询，依据用户权限、创建时间、提醒设置等元数据缩小范围。
2. **内容填充与匹配 (`fillVersion`)**：通过 DispatchManager 加载笔记的最新版本内容，并在内存中对路径、标题、标签及正文进行全文检索。

```php
// SearchManager.php 内存匹配核心算法
private function matches(array $candidate, string $wordLower): bool {
    $path = mb_strtolower((string)$candidate["categoryPath"]);
    $title = $candidate["title"] !== null ? mb_strtolower((string)$candidate["title"]) : "";
    $tagsStr = mb_strtolower(implode(",", $candidate["tags"] ?? []));
    $contentStr = mb_strtolower(implode(" ", $candidate["contentPieces"] ?? []));
    return (mb_strpos($path, $wordLower) !== false)
        || (mb_strpos($title, $wordLower) !== false)
        || (mb_strpos($tagsStr, $wordLower) !== false)
        || (mb_strpos($contentStr, $wordLower) !== false);
}
```

这种设计平衡了查询性能与逻辑复杂性，能够快速响应多维度的复杂搜索需求。

# 三、 系统扩展功能的设计与实现

## 3.1 文件存储: markdown和富文本

系统通过 `NoteType` 枚举区分笔记类型。Markdown 笔记使用 `markdown.js` 渲染；富文本笔记在 `NoteDetail.js`
中利用 `contenteditable` 容器，配合 `TextEditCommands.js` 提供的 `wrapSelection` 等工具函数实现排版。

```javascript
// NoteDetail.js 中的渲染逻辑
if (d.type === NoteType.MARKDOWN) {
    preview.innerHTML = markdown.render(text.value || ''); // Markdown 模式渲染预览
    preview.contentEditable = false;
    text.classList.remove('hidden');
} else {
    preview.innerHTML = d.content || ''; // 富文本模式直接显示内容
    preview.contentEditable = true;
    text.classList.add('hidden');
}
```

## 3.2 搜索

搜索功能由 `SearchManager.php` 实现，支持关键词、标签、时间范围及排序的多维复合查询。其核心逻辑在于先通过 SQL
筛选元数据，再在内存中完成复杂的内容匹配。

```php
// SearchManager.php 中的基础过滤逻辑
$sql = "
    SELECT n.id AS note_id, r.category_id AS category_id, c.path AS category_path, ...
    FROM tb_category c
    JOIN tb_role r ON c.id = r.category_id
    JOIN tb_note n ON n.id = r.note_id
    WHERE " . implode(" AND ", $conds) . "
    ORDER BY n.create_time DESC
";
```

## 3.3 私密笔记

私密笔记基于路径前缀标识（默认为 `/私密`）进行物理路径隔离。后端 `CategoryManager.php` 的 `searchPrivateChildren`
强制要求传入 `privatePassword` 并通过 `UserManager.php` 的 `verifyPrivatePassword` 方法进行验证：

```php
// CategoryManager.php 私密分类查询逻辑
public function searchPrivateChildren(string $userId, array $dto): array {
    $parent = $this->findById($userId, $dto["categoryId"]);
    if (!self::isChildOrSelf($parent["path"], self::PRIVATE_ROOT)) {
        throw new ServerException(HttpResponseCode::NOT_ACCEPTABLE, "普通分类, 应当以普通的APi查询!");
    }
    if (!$this->userManager?->verifyPrivatePassword($userId, (string)$dto["privatePassword"])) {
        throw new ServerException(HttpResponseCode::FORBIDDEN, "隐私密码错误!");
    }
    return $this->searchChildrenByPath($userId, $parent["path"]);
}
```

## 3.4 笔记回收站

回收站功能通过逻辑分类移动实现。前端 `NoteActions.js` 中的 `ensureRecycleCategory`
确保目标分类存在，随后通过 `noteApi.updateCategory` 将笔记移入。

```javascript
// NoteActions.js 移入回收站逻辑
const recycle = await ensureRecycleCategory();
await noteApi.updateCategory({noteId: n.id, categoryId: recycle.id});
```

## 3.5 拖拽排序与分类管理

分类管理支持通过 HTML5 Drag and Drop API 调整层级。在 `Item.js` 中，拖拽分类到另一个分类会触发 `categoryApi.move`
接口，后端 `CategoryManager.php` 递归更新所有受影响的路径。

```javascript
// Item.js 中的拖拽释放逻辑
item.addEventListener('drop', async (e) => {
    const dragCatId = e.dataTransfer.getData('text/category');
    if (dragCatId && dragCatId !== c.id) {
        // 移动分类并重新加载侧边栏
        await categoryApi.move({categoryId: dragCatId, targetParentId: c.id});
        window.dispatchEvent(new CustomEvent('ReloadCategory', {detail: {id: currentId}}));
    }
});
```

## 3.6 笔记标签管理

标签系统通过 `TagManager.php` 维护 `tb_tag` 表。支持单笔记标签管理及全局标签云筛选。

```php
// TagManager.php 批量复制标签逻辑
public function batchCopyTags(string $userId, array $tagDtos): void {
    $stmt = $this->pdo->prepare("INSERT OR IGNORE INTO tb_tag (user_id, note_id, tag) VALUES (:user_id, :note_id, :tag)");
    foreach ($tagDtos as $dto) {
        $stmt->execute(['user_id' => $userId, 'note_id' => $dto['noteId'], 'tag' => $dto['tag']]);
    }
}
```

## 3.7 笔记搜索功能增强

全文搜索功能增强体现在对路径、标题、标签及正文的全维度匹配。`SearchManager.php` 通过 `fillVersion`
方法获取候选笔记后，调用 `matches` 方法进行内存检索，确保搜索结果包含所有关键维度。

```php
// SearchManager.php 中的内存匹配逻辑
private function matches(array $candidate, string $wordLower): bool {
    $path = mb_strtolower((string)$candidate["categoryPath"]);
    $title = $candidate["title"] !== null ? mb_strtolower((string)$candidate["title"]) : "";
    $tagsStr = mb_strtolower(implode(",", $candidate["tags"] ?? []));
    $contentStr = mb_strtolower(implode(" ", $candidate["contentPieces"] ?? []));
    return (mb_strpos($path, $wordLower) !== false)
        || (mb_strpos($title, $wordLower) !== false)
        || (mb_strpos($tagsStr, $wordLower) !== false)
        || (mb_strpos($contentStr, $wordLower) !== false);
}
```

## 3.8 笔记排序与分组

系统支持按创建时间、修改时间等多个维度进行排序。排序逻辑在 `SearchManager.php` 中实现，通过 `SortList`
类解析排序参数，并使用 `usort` 配合生成的比较器完成结果集排序。

```php
// SearchManager.php 排序实现逻辑
$sortList = SortList::fromArray($sortListDto);
usort($filled, $sortList->buildComparator());
```

## 3.9 多语言支持

系统通过 `i18n.js` 实现国际化支持，通过 `detectLocale` 自动识别浏览器语言或读取本地存储。`setLocale`
方法在切换语言时会持久化设置并通知所有订阅了语言变更事件的组件进行响应式更新。

```javascript
// i18n.js 语言设置逻辑
setLocale(l) {
    this.locale = l;
    localStorage.setItem('app_locale', l);
    this.listeners.forEach(cb => cb(l)); // 通知所有订阅组件更新语言
}
```

## 3.10 主题切换与数据统计

主题切换通过 `ThemePanel.js` 动态修改 `document.body` 的 `classList`。通过移除旧主题类并添加新主题类，配合 CSS
变量实现全局样式的即时切换。

```javascript
// ThemePanel.js 主题切换核心逻辑
row.onclick = () => {
    document.body.classList.remove('theme-dark', 'theme-sepia', 'theme-green', 'theme-blue');
    if (t.id !== 'theme-light') {
        document.body.classList.add(t.id);
    }
    setTheme(t.id);
    localStorage.setItem('theme', t.id);
    onClose();
};
```

## 3.11 笔记导出

支持将笔记导出为 Markdown (.md) 或 HTML 格式。导出逻辑封装在 `Exporters.js` 中，利用 `Blob`
对象生成临时下载链接，并根据笔记类型（Markdown/富文本）选择性地进行内容渲染或直接导出。

```javascript
// Exporters.js 导出 Markdown 逻辑
const isMarkdown = currentNote.type === NoteType.MARKDOWN;
const content = isMarkdown ? text.value : preview.innerHTML;
if (type === 'MD') {
    const blob = new Blob([content || ''], {type: 'text/markdown'});
    a.href = URL.createObjectURL(blob);
    a.download = nameBase + '.md';
}
```

## 3.12 数据备份与恢复

系统支持通过 ZIP 数据包进行导入。后端 `api/file/load_in.php` 接收上传的 ZIP 文件后，使用 `ZipArchive`
进行解压，随后通过 `glob` 匹配并解析其中的 JSON 格式笔记数据，最终返回对象数组供后续导入流程使用。

```php
// load_in.php 解压与解析逻辑
$zip = new ZipArchive();
if ($zip->open($uploadedFile) === TRUE) {
    $zip->extractTo($extractDir);
    $zip->close();
}
foreach (glob("$extractDir/*.json") as $jsonFile) {
    $jsonData = file_get_contents($jsonFile);
    $decoded = json_decode($jsonData);
    if ($decoded !== null) $objects[] = $decoded;
}
```

## 3.13 富文本编辑器

富文本模式下，编辑器利用 `contenteditable` 特性提供编辑能力。样式编排通过 `TextEditCommands.js`
封装的指令实现，例如 `wrapSelection` 方法利用 `window.getSelection()` 获取选区并使用 `surroundContents` 在选区外层包裹指定的
HTML 标签。

```javascript
// TextEditCommands.js 样式包裹逻辑
export function wrapSelection(preview, tag) {
    if (!preview.isContentEditable) return;
    const sel = window.getSelection();
    if (!sel || sel.rangeCount === 0) return;
    const range = sel.getRangeAt(0);
    const elWrap = document.createElement(tag);
    range.surroundContents(elWrap);
}
```

## 3.14 Markdown 笔记

Markdown 笔记集成解析器支持预览。系统在 `NoteDetail.js` 中根据笔记类型决定渲染策略，Markdown 模式下将 `textarea`
的内容传递给 `markdown.render` 方法，并将结果实时更新到预览区域。

```javascript
// NoteDetail.js Markdown 渲染逻辑
if (d.type === NoteType.MARKDOWN) {
    preview.innerHTML = markdown.render(text.value || '');
    preview.contentEditable = false;
    text.classList.remove('hidden');
    editor.classList.add('split-view');
}
```

## 3.15 日历视图

日历视图主要展示带有提醒时间的笔记。`CalendarManager.php` 通过调用 `SearchManager`
的基础过滤接口，配合指定的提醒时间范围（`Range`）来检索符合条件的笔记，并填充版本信息供前端展示。

```php
// CalendarManager.php 按提醒范围查询逻辑
public function onReminderTimeRange(string $userId, Range $range): array {
    $base = $this->searchManager->basicFilter($userId, null, null, true, $range);
    return $this->searchManager->fillVersion($base, null, null, $userId);
}
```

## 3.16 笔记提醒功能

提醒功能通过更新 `tb_note` 表的 `reminder_time` 字段实现。在 `NoteManager.php` 中，系统会校验提醒时间是否晚于当前时间，并执行
SQL 更新操作，支持设置或取消提醒。

```php
// NoteManager.php 设置提醒时间逻辑
public function setReminderTime(string $userId, string $noteId, ?int $reminderTime): void {
    $stmt = $this->pdo->prepare("
        UPDATE tb_note
        SET reminder_time = :rt
        WHERE id = :id AND deleted = 0
    ");
    $stmt->execute(["rt" => (int)$reminderTime, "id" => $noteId]);
}
```

## 3.17 历史记录

系统基于全量快照模式实现版本管理。每次保存笔记时，`NoteVersionManager.php` 的 `save`
方法会将当前的标题、内容、修改时间及版本号等元数据持久化到 `tb_note_version` 表中。

```php
// NoteVersionManager.php 保存版本快照逻辑
public function save(array $entity): void {
    $stmt = $this->pdo->prepare("
        INSERT INTO tb_note_version(id, version, note_id, user_id, comment, title, content, modified_time)
        VALUES(:id, :version, :note_id, :user_id, :comment, :title, :content, :modified_time)
    ");
    $stmt->execute($entity);
}
```

## 3.18 多用户支持

系统通过 `UserManager.php` 隔离用户数据。每个新用户注册后，系统会自动调用 `CategoryManager.php` 的 `generatorDefault`
方法，为用户初始化“未分类”、“工作”、“最近删除”及“私密”等核心分类路径。

```php
// CategoryManager.php 初始化默认分类逻辑
public function generatorDefault(string $userId): void {
    $defaults = ["/未分类", "/工作", "/最近删除", self::PRIVATE_ROOT];
    $sql = "INSERT OR IGNORE INTO tb_category(id, user_id, path, count, deleted) VALUES (?, ?, ?, 0, 0), (?, ?, ?, 0, 0), (?, ?, ?, 0, 0), (?, ?, ?, 0, 0)";
    $params = [UUID::generate(), $userId, $defaults[0], UUID::generate(), $userId, $defaults[1], UUID::generate(), $userId, $defaults[2], UUID::generate(), $userId, $defaults[3]];
    $this->pdo->prepare($sql)->execute($params);
}

```

## 3.19 笔记分享

分享功能支持通过令牌将笔记“转存”到当前用户账号。在 `ShareManager.php` 的 `fork` 逻辑中，系统会自动调用 `copyCategoryTo`
递归重建作者的分类路径，并同步复制笔记关联的所有标签。

```php
// ShareManager.php 分享转存核心逻辑
public function fork(string $userId, string $token): array {
    $share = $this->findShare($token);
    $authorId = $this->roleManager->findAuthor($share["noteId"]);
    $authorRole = $this->roleManager->queryRoleEntity($authorId, $share["noteId"]);
    $categoryId = $this->categoryManager->copyCategoryTo($userId, (string)$authorRole["categoryId"]);
    $this->tagManager->copyTags($userId, $authorId, $share["noteId"]);
}
```

## 3.20 后端：ApplicationContext 管理器生命周期管理

后端采用了中心化的生命周期管理模式。通过 `ApplicationContext` 充当“服务定位器”，在系统启动时统一初始化所有 Manager
组件并注入必要的 PDO 与 Logger 实例。这种设计极大地简化了复杂业务逻辑（如 `DispatchManager`）在跨组件协作时的调用成本。

```php
// ApplicationContext.php 中心化初始化
private function initializeManagers(): void {
    $this->managers['NoteManager'] = new NoteManager();
    $this->managers['DispatchManager'] = new DispatchManager();
    // ...
    foreach ($this->managers as $manager) {
        $manager->init($this); // 注入全局上下文与依赖
    }
}
```

## 3.21 全局唯一标识（UUID）驱动的数据一致性

为了保证在分布式扩展（如未来迁移到分布式数据库）或数据导入导出时的 ID 冲突问题，系统全面弃用了数据库自增主键，改用 UUID
方案。无论是用户、笔记还是分类，均在应用层生成 36 位唯一标识，确保了跨环境的数据一致性。

```php
// UUID.php 后端统一标识生成
public static function generate(): string {
    return sprintf('%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
        mt_rand(0, 0xffff), mt_rand(0, 0xffff),
        mt_rand(0, 0xffff),
        mt_rand(0, 0x0fff) | 0x4000,
        mt_rand(0, 0x3fff) | 0x8000,
        mt_rand(0, 0xffff), mt_rand(0, 0xffff), mt_rand(0, 0xffff)
    );
}
```

# 五. 实践心得体会

- 前端技术学习
- php 后端技术学习
- vibe coding 技术实践

