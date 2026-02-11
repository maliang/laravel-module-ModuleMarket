# ModuleMarket 模块

## 模块简介

ModuleMarket 是模块市场模块，提供模块管理、分类、版本、下载、评分、开发者入驻功能。作为 Core 层模块（priority=5），为模块化系统提供模块发现和分发能力。

### 核心特性

- **模块管理**：模块发布、审核、上下架
- **版本管理**：支持多版本发布和更新
- **分类体系**：模块分类和标签
- **评分系统**：用户评分和评论
- **开发者入驻**：开发者认证和管理
- **下载统计**：下载次数统计
- **模块购买**：支持付费模块（集成 Commerce）
- **本地模块管理**：管理已安装模块、更新、许可证
- **安全扫描**：自动检测模块安全风险
- **版本备份与回滚**：支持模块版本备份和回滚

## CLI 命令

```bash
# 列出所有已安装模块
php artisan module:list
php artisan module:list --source=market
php artisan module:list --json

# 打包模块
php artisan module:pack Shop
php artisan module:pack Shop --output=/path/to/output

# 安装模块（从 ZIP 包）
php artisan module:install /path/to/shop-1.0.0.zip
php artisan module:install https://example.com/shop-1.0.0.zip
php artisan module:install /path/to/module.zip --force --skip-scan

# 检查更新
php artisan module:update --check
php artisan module:update Shop --check

# 执行更新
php artisan module:update Shop
php artisan module:update --force

# 安全扫描
php artisan module:scan Shop
php artisan module:scan /path/to/module.zip --report

# 回滚模块
php artisan module:rollback Shop --list
php artisan module:rollback Shop

# 初始化模块元数据
php artisan module:init-meta --dry-run
php artisan module:init-meta
```

## 服务类

### ModuleManager

统一管理本地模块的元数据：

```php
use Modules\ModuleMarket\Services\ModuleManager;

$manager = app(ModuleManager::class);

// 获取所有模块
$modules = $manager->all();

// 获取单个模块
$module = $manager->get('Shop');

// 按来源筛选
$coreModules = $manager->getCoreModules();
$marketModules = $manager->getMarketModules();
$localModules = $manager->getLocalModules();

// 检查依赖
$missing = $manager->checkDependencies('Shop');
$dependents = $manager->getDependents('Member');

// 更新 module.json
$manager->updateModuleJson('Shop', ['version' => '1.1.0']);
$manager->setLicense('Shop', ['type' => 'commercial', 'key' => 'xxx']);
```

### LicenseService

许可证验证服务：

```php
use Modules\ModuleMarket\Services\LicenseService;

$license = app(LicenseService::class);

// 验证许可证
$result = $license->verify('Shop');
if ($result->isValid()) {
    // 许可证有效
}

// 激活许可证
$result = $license->activate('Shop', 'LICENSE-KEY-XXX');

// 检查功能权限
if ($license->hasFeature('Shop', 'advanced')) {
    // 高级功能可用
}

// 获取许可证状态
$status = $license->getStatus('Shop');
```

### UpdateService

模块更新服务：

```php
use Modules\ModuleMarket\Services\UpdateService;

$updater = app(UpdateService::class);

// 检查所有模块更新
$updates = $updater->checkAll();

// 检查单个模块
$info = $updater->check('Shop');

// 执行更新
$result = $updater->update('Shop');

// 备份模块
$result = $updater->backup('Shop');

// 获取备份列表
$backups = $updater->getBackups('Shop');

// 回滚
$result = $updater->rollback('Shop', $backupPath);
```

### SecurityScanner

安全扫描服务：

```php
use Modules\ModuleMarket\Services\SecurityScanner;

$scanner = app(SecurityScanner::class);

// 扫描模块目录
$result = $scanner->scan('/path/to/Module');

// 扫描 ZIP 包
$result = $scanner->scanZip('/path/to/module.zip');

if (!$result->isPassed()) {
    foreach ($result->getIssues() as $issue) {
        echo "{$issue['severity']}: {$issue['message']}\n";
    }
}

// 生成报告
$report = $scanner->generateReport($result);
```

## 数据模型

### MarketModule（市场模块）

- `developer_id`：开发者ID
- `category_id`：分类ID
- `name`：模块名称（唯一）
- `slug`：URL 友好名称
- `title`：显示标题
- `summary`：简介
- `description`：详细描述
- `icon`：图标
- `screenshots`：截图（JSON数组）
- `tags`：标签（JSON数组）
- `homepage`：主页
- `repository`：代码仓库
- `license`：许可证
- `price`：价格（0=免费）
- `status`：状态（0=待审核，1=已发布，2=已下架）
- `downloads_count`：下载次数
- `ratings_count`：评分数量
- `rating_avg`：平均评分
- `published_at`：发布时间

### ModuleVersion（模块版本）

- `module_id`：模块ID
- `version`：版本号（如 1.0.0）
- `changelog`：更新日志
- `download_url`：下载地址
- `file_size`：文件大小（字节）
- `file_hash`：文件哈希（用于验证）
- `requires`：依赖模块（JSON数组）
- `status`：状态（0=草稿，1=已发布）

### Category（分类）

- `name`：分类名称
- `slug`：URL 友好名称
- `parent_id`：父分类ID
- `sort_order`：排序

### Developer（开发者）

- `user_id`：用户ID
- `name`：开发者名称
- `email`：邮箱
- `website`：网站
- `bio`：简介
- `status`：状态（0=待审核，1=已认证）

### ModuleDownload（下载记录）

- `module_id`：模块ID
- `version_id`：版本ID
- `user_id`：用户ID
- `ip`：IP地址

### ModuleRating（评分）

- `module_id`：模块ID
- `user_id`：用户ID
- `rating`：评分（1-5）
- `comment`：评论
- `status`：状态（0=待审核，1=已通过）

## API 列表

### 公开接口

```
GET    /api/market/modules              模块列表
GET    /api/market/modules/{slug}       模块详情
GET    /api/market/modules/{slug}/versions  版本列表
GET    /api/market/modules/{slug}/download  下载模块
GET    /api/market/modules/{slug}/ratings   评分列表
POST   /api/market/modules/{slug}/rate      评分（需登录）
GET    /api/market/categories           分类列表
GET    /api/market/developers           开发者列表
POST   /api/market/developers/apply     申请成为开发者（需登录）
```

### 后台管理接口

```
# 市场模块管理
GET|POST       /api/admin/modulemarket/modules
GET|PUT|DELETE /api/admin/modulemarket/modules/{id}
GET|POST       /api/admin/modulemarket/categories
GET|POST       /api/admin/modulemarket/developers

# 本地模块管理（已安装模块）
GET    /api/admin/modulemarket/local/ui           列表页 Schema
GET    /api/admin/modulemarket/local              已安装模块列表
GET    /api/admin/modulemarket/local/{name}       模块详情
POST   /api/admin/modulemarket/local/check-updates 检查所有更新
POST   /api/admin/modulemarket/local/{name}/update 更新模块
POST   /api/admin/modulemarket/local/{name}/activate 激活许可证
POST   /api/admin/modulemarket/local/{name}/scan  安全扫描
GET    /api/admin/modulemarket/local/{name}/backups 备份列表
POST   /api/admin/modulemarket/local/{name}/rollback 回滚版本
```

## module.json 扩展规范

模块的 `module.json` 支持以下扩展字段：

```json
{
    "name": "Shop",
    "alias": "shop",
    "description": "商城模块",
    "version": "1.2.0",
    "type": "business",
    "priority": 0,
    
    "source": "market",
    "market_id": "lartrix/shop",
    "repository": "https://github.com/lartrix/shop-module",
    
    "requires": ["Member", "Commerce"],
    
    "license": {
        "type": "commercial",
        "key": "SHOP-XXXX-XXXX-XXXX",
        "domains": {
            "production": "example.com",
            "development": "dev.example.com"
        },
        "expires_at": "2027-02-09",
        "features": ["all"]
    },
    
    "installed": {
        "at": "2026-02-09T10:30:00Z",
        "from_version": "1.1.0",
        "by": "market"
    },
    
    "providers": [
        "Modules\\Shop\\Providers\\ShopServiceProvider"
    ]
}
```

### 字段说明

| 字段 | 类型 | 说明 |
|------|------|------|
| `version` | string | 模块版本号（语义化版本） |
| `source` | string | 来源：`core`（核心）、`market`（市场）、`local`（本地） |
| `market_id` | string | 市场模块唯一标识 |
| `repository` | string | 代码仓库地址 |
| `license.type` | string | 许可证类型：`free`、`commercial`、`subscription` |
| `license.key` | string | 许可证密钥 |
| `license.domains` | object | 授权域名（支持生产和开发双域名） |
| `license.expires_at` | string | 许可证过期时间 |
| `installed.at` | string | 安装时间 |
| `installed.by` | string | 安装方式：`market`、`cli`、`manual` |

## 集成 Commerce

ModuleMarket 依赖 Commerce 模块实现付费模块购买：

```php
// MarketModule 实现 Purchasable 接口
class MarketModule extends Model implements Purchasable
{
    public function getPurchasableId(): string
    {
        return 'module:' . $this->id;
    }
    
    public function getPurchasablePrice(): int
    {
        return intval($this->price * 100); // 转换为分
    }
    
    // ... 实现其他方法
}

// 购买模块
$order = $orderService->createOrder($userId, [
    [
        'purchasable_type' => 'module',
        'purchasable_id' => $module->id,
        'quantity' => 1,
    ],
]);
```

## 依赖关系

### 被依赖
- 无

### 依赖
- **Member**：用户和开发者关联
- **Commerce**：付费模块购买
- **Payment**：支付处理
- **Comment**：模块评论（使用 HasComments Trait）

## 注意事项

1. **安全审核**：模块发布前需要安全审核
2. **版本管理**：遵循语义化版本规范
3. **依赖检查**：安装前检查依赖模块
4. **文件验证**：下载后验证文件哈希
5. **许可证**：明确模块许可证

## 许可证

本模块遵循项目整体许可证。
