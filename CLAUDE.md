# ModuleMarket 模块 - Claude 开发指令

## 模块定位

ModuleMarket 是 Lartrix 框架的模块市场核心模块，负责：
- **本地模块管理**：已安装模块的元数据管理、更新、回滚
- **许可证验证**：收费模块的许可证验证和域名绑定
- **安全扫描**：模块代码的安全性检查
- **远程市场**：模块市场的浏览、搜索、下载（服务端 API）

## 核心服务

### ModuleManager
统一管理模块元数据，读写 module.json：

```php
// ✅ 正确：使用 ModuleManager 读取模块信息
$manager = app(ModuleManager::class);
$modules = $manager->getAllModules();
$meta = $manager->getModuleMeta('Shop');

// ❌ 错误：直接读取 module.json
$json = json_decode(file_get_contents('Modules/Shop/module.json'));
```

### LicenseService
许可证验证和域名绑定：

```php
// ✅ 正确：验证许可证
$licenseService = app(LicenseService::class);
$result = $licenseService->verify('Shop');
if (!$result['valid']) {
    throw new LicenseException($result['message']);
}

// ✅ 正确：激活许可证
$licenseService->activate('Shop', 'LICENSE-KEY-HERE');
```

### UpdateService
版本检测和更新管理：

```php
// ✅ 正确：检查更新
$updateService = app(UpdateService::class);
$updates = $updateService->checkUpdates();

// ✅ 正确：执行更新（自动备份）
$updateService->update('Shop', '1.1.0');

// ✅ 正确：回滚到之前版本
$updateService->rollback('Shop', '1.0.0');
```

### SecurityScanner
模块安全扫描：

```php
// ✅ 正确：扫描模块
$scanner = app(SecurityScanner::class);
$result = $scanner->scan('Shop');
if (!$result['safe']) {
    foreach ($result['issues'] as $issue) {
        Log::warning("Security issue: {$issue['message']}");
    }
}
```

## CLI 命令

| 命令 | 说明 |
|------|------|
| `module:list` | 列出所有已安装模块 |
| `module:pack {name}` | 打包模块为 zip |
| `module:install {path}` | 从 zip 安装模块 |
| `module:update {name}` | 更新模块到最新版本 |
| `module:scan {name}` | 安全扫描模块 |
| `module:rollback {name} {version}` | 回滚到指定版本 |
| `module:init-meta` | 初始化所有模块的元数据 |

## module.json 规范

```json
{
    "name": "Shop",
    "alias": "shop",
    "description": "商城模块",
    "version": "1.0.0",
    "type": "business",
    "priority": 0,
    "source": "local",
    "market_id": null,
    "repository": null,
    "requires": ["Member", "Commerce"],
    "license": {
        "type": "free",
        "key": null,
        "domains": null,
        "expires_at": null
    },
    "providers": [...],
    "files": []
}
```

### 字段说明

| 字段 | 必填 | 说明 |
|------|------|------|
| `version` | 是 | 语义化版本号 (x.y.z) |
| `source` | 是 | 来源：`core`/`local`/`market` |
| `market_id` | 否 | 市场模块 ID（从市场安装时设置） |
| `repository` | 否 | Git 仓库地址 |
| `license.type` | 是 | 许可证类型：`free`/`commercial` |
| `license.key` | 否 | 许可证密钥 |
| `license.domains` | 否 | 授权域名列表 |

## 工作流偏好

1. **安全优先**：任何模块安装/更新前必须通过安全扫描
2. **版本规范**：严格遵循语义化版本规范
3. **依赖检查**：安装前检查所有依赖模块是否存在
4. **自动备份**：更新前自动备份当前版本

## 特定约束

### 必须遵守

1. **使用服务类**：通过 ModuleManager/LicenseService/UpdateService 操作，不要直接操作文件
2. **版本格式**：必须使用 `x.y.z` 格式的语义化版本
3. **许可证验证**：收费模块必须验证许可证后才能使用
4. **安全扫描**：从外部安装的模块必须通过安全扫描

### 禁止操作

1. 不要直接修改 module.json，使用 ModuleManager
2. 不要跳过安全扫描安装外部模块
3. 不要硬编码许可证密钥
4. 不要在没有备份的情况下执行更新

## 代码风格

```php
// ✅ 正确：使用依赖注入
public function __construct(
    private ModuleManager $moduleManager,
    private LicenseService $licenseService
) {}

// ✅ 正确：使用服务方法
$modules = $this->moduleManager->getModulesBySource('market');

// ❌ 错误：直接操作文件系统
$modules = glob(base_path('Modules/*/module.json'));
```

## 测试要点

1. **模块安装**：测试依赖检查、安全扫描、文件解压
2. **许可证验证**：测试域名绑定、过期检查、在线验证
3. **版本更新**：测试备份、更新、回滚流程
4. **安全扫描**：测试危险函数检测、SQL 注入检测

---

**最后更新**：2026-02-11
