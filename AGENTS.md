# ModuleMarket 模块 - AI Agent 工作指南

## 模块定位

| 属性 | 值 |
|------|-----|
| 类型 | core |
| 优先级 | 5 |
| 依赖 | Member, Commerce, Payment |

ModuleMarket 是 Lartrix 框架的模块市场核心模块，提供本地模块管理和远程市场功能。

## 目录导航

```
ModuleMarket/
├── app/
│   ├── Console/Commands/
│   │   ├── ListModulesCommand.php       ← module:list 命令
│   │   ├── PackCommand.php              ← module:pack 打包命令
│   │   ├── InstallModuleCommand.php     ← module:install 安装命令
│   │   ├── UpdateModuleCommand.php      ← module:update 更新命令
│   │   ├── ScanModuleCommand.php        ← module:scan 安全扫描
│   │   ├── RollbackModuleCommand.php    ← module:rollback 回滚命令
│   │   └── InitModuleMetaCommand.php    ← module:init-meta 初始化元数据
│   ├── Http/Controllers/Admin/
│   │   └── LocalModuleController.php    ← 本地模块管理 API
│   ├── Models/
│   │   ├── MarketModule.php             ← 市场模块（远程）
│   │   ├── ModuleVersion.php            ← 模块版本
│   │   ├── ModuleCategory.php           ← 模块分类
│   │   ├── ModuleRating.php             ← 模块评分
│   │   └── Developer.php                ← 开发者
│   ├── Services/
│   │   ├── ModuleManager.php            ← 模块元数据管理 ⭐
│   │   ├── LicenseService.php           ← 许可证验证 ⭐
│   │   ├── UpdateService.php            ← 版本更新管理 ⭐
│   │   └── SecurityScanner.php          ← 安全扫描 ⭐
│   └── Providers/
│       └── ModuleMarketServiceProvider.php
├── config/config.php                     ← 配置文件
├── database/migrations/
└── routes/api.php                        ← API 路由
```

## 核心服务详解

### ModuleManager - 模块元数据管理

**职责**：统一管理所有模块的 module.json 元数据

**主要方法**：
- `getAllModules()` - 获取所有模块列表
- `getModuleMeta(string $name)` - 获取单个模块元数据
- `updateModuleMeta(string $name, array $data)` - 更新模块元数据
- `getModulesBySource(string $source)` - 按来源筛选模块
- `checkDependencies(string $name)` - 检查模块依赖

### LicenseService - 许可证验证

**职责**：收费模块的许可证验证和域名绑定

**主要方法**：
- `verify(string $moduleName)` - 验证模块许可证
- `activate(string $moduleName, string $key)` - 激活许可证
- `checkDomain(string $moduleName)` - 检查域名绑定
- `refreshOnline(string $moduleName)` - 在线刷新验证

### UpdateService - 版本更新管理

**职责**：模块版本检测、更新、备份、回滚

**主要方法**：
- `checkUpdates()` - 检查所有模块更新
- `checkModuleUpdate(string $name)` - 检查单个模块更新
- `update(string $name, string $version)` - 执行更新
- `backup(string $name)` - 备份模块
- `rollback(string $name, string $version)` - 回滚到指定版本
- `getBackups(string $name)` - 获取备份列表

### SecurityScanner - 安全扫描

**职责**：模块代码安全性检查

**主要方法**：
- `scan(string $moduleName)` - 扫描模块
- `scanFile(string $filePath)` - 扫描单个文件

**检测项**：
- 危险函数：`eval`, `exec`, `system`, `shell_exec`, `passthru`
- SQL 注入：原始 SQL 拼接
- 文件操作：危险的文件包含
- 代码注入：动态代码执行

## CLI 命令

| 命令 | 文件 | 说明 |
|------|------|------|
| `module:list` | ListModulesCommand.php | 列出所有模块及状态 |
| `module:pack {name}` | PackCommand.php | 打包模块为 zip |
| `module:install {path}` | InstallModuleCommand.php | 从 zip 安装模块 |
| `module:update {name}` | UpdateModuleCommand.php | 更新模块 |
| `module:scan {name}` | ScanModuleCommand.php | 安全扫描 |
| `module:rollback {name} {version}` | RollbackModuleCommand.php | 回滚版本 |
| `module:init-meta` | InitModuleMetaCommand.php | 初始化元数据 |

## API 路由

### 本地模块管理

```
GET    /api/admin/module-market/local           - 获取本地模块列表
GET    /api/admin/module-market/local/{name}    - 获取模块详情
POST   /api/admin/module-market/local/{name}/scan     - 安全扫描
POST   /api/admin/module-market/local/{name}/update   - 更新模块
POST   /api/admin/module-market/local/{name}/rollback - 回滚版本
POST   /api/admin/module-market/local/{name}/license  - 激活许可证
GET    /api/admin/module-market/local/{name}/backups  - 获取备份列表
```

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

### source 字段值

| 值 | 说明 |
|------|------|
| `core` | 核心模块，随框架发布 |
| `local` | 本地开发的模块 |
| `market` | 从模块市场安装的模块 |

### license.type 字段值

| 值 | 说明 |
|------|------|
| `free` | 免费模块 |
| `commercial` | 收费模块，需要许可证 |

## 修改指南

### 添加新的 CLI 命令
→ `app/Console/Commands/` 创建新命令
→ 在 `ModuleMarketServiceProvider` 中注册

### 修改模块管理逻辑
→ `app/Services/ModuleManager.php`

### 修改许可证验证逻辑
→ `app/Services/LicenseService.php`

### 修改安全扫描规则
→ `app/Services/SecurityScanner.php`

### 修改更新/回滚逻辑
→ `app/Services/UpdateService.php`

### 修改配置项
→ `config/config.php`

## 配置项

```php
// config/config.php
return [
    // 许可证配置
    'license' => [
        'api_url' => env('MODULE_LICENSE_API', 'https://api.lartrix.com/license'),
        'verify_interval' => 86400, // 验证间隔（秒）
    ],
    
    // 更新配置
    'update' => [
        'api_url' => env('MODULE_UPDATE_API', 'https://api.lartrix.com/modules'),
        'backup_path' => storage_path('module-backups'),
        'max_backups' => 5,
    ],
    
    // 安全扫描配置
    'security' => [
        'dangerous_functions' => ['eval', 'exec', 'system', ...],
        'scan_extensions' => ['php'],
    ],
    
    // 市场 API 配置
    'market' => [
        'api_url' => env('MODULE_MARKET_API', 'https://api.lartrix.com/market'),
    ],
];
```

## 开发规范

1. **使用服务类**：通过 ModuleManager/LicenseService/UpdateService 操作
2. **版本格式**：必须使用语义化版本 `x.y.z`
3. **安全扫描**：外部模块安装前必须扫描
4. **自动备份**：更新前自动备份当前版本

## 与其他模块的关系

```
Member ──────────────┐
                     │
Commerce ────────────┼──→ ModuleMarket
                     │
Payment ─────────────┘
                          ↓ 提供服务
                     所有其他模块（元数据管理、更新、许可证）
```

## 测试要点

1. **模块安装**：依赖检查、安全扫描、文件解压
2. **许可证验证**：域名绑定、过期检查、在线验证
3. **版本更新**：备份、更新、回滚流程
4. **安全扫描**：危险函数检测、SQL 注入检测
5. **CLI 命令**：所有命令的正常和异常场景

## 相关文档

- [README.md](./README.md) - 用户使用文档
- [CLAUDE.md](./CLAUDE.md) - Claude 开发指令
