<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>{{ config('app.name', 'DDWL-ERP') }} - 电子厂管理系统</title>
    <meta name="description" content="DDWL-ERP 电子厂管理系统：主数据、销售、采购、库存、生产、质量、BOM、财务、人力、研发与电商对接一体化管理。">
    <link rel="stylesheet" href="{{ asset('css/bootstrap.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/all.min.css') }}">
    <link rel="stylesheet" href="{{ asset('css/portal.css') }}">
</head>
<body class="portal-body">

<nav class="navbar navbar-expand-lg portal-nav sticky-top">
    <div class="container">
        <a class="navbar-brand" href="{{ url('/') }}">
            <span class="portal-brand-icon"><i class="fa-solid fa-industry"></i></span>
            <span>
                DDWL-ERP
                <span class="brand-sub">电子厂管理系统</span>
            </span>
        </a>
        <button class="navbar-toggler border-0" type="button" data-bs-toggle="collapse" data-bs-target="#portalNav" aria-controls="portalNav" aria-expanded="false" aria-label="展开导航">
            <span class="navbar-toggler-icon"></span>
        </button>
        <div class="collapse navbar-collapse" id="portalNav">
            <ul class="navbar-nav ms-auto align-items-lg-center">
                <li class="nav-item"><a class="nav-link" href="#modules">功能模块</a></li>
                <li class="nav-item"><a class="nav-link" href="#capabilities">系统能力</a></li>
                <li class="nav-item"><a class="nav-link" href="#overview">数据概览</a></li>
                <li class="nav-item ms-lg-3 mt-2 mt-lg-0">
                    <a class="btn btn-primary px-3" href="{{ route('login') }}">
                        <i class="fa-solid fa-right-to-bracket me-1"></i>登录系统
                    </a>
                </li>
            </ul>
        </div>
    </div>
</nav>

<header class="portal-hero">
    <div class="container">
        <span class="portal-badge">
            <i class="fa-solid fa-shield-halved"></i>
            Laravel 12 · PHP 8.3 · openEuler 就绪
        </span>
        <h1>
            面向电子制造全流程的<br>
            <span class="accent">ERP 管理系统</span>
        </h1>
        <p class="lead">
            从物料编码、多阶 BOM 到生产工单、质量检验，再到采购销售、库存仓储与总账财务，
            一套系统贯通电子厂的计划、执行与核算。权限按岗位隔离，操作全程留痕。
        </p>
        <div class="d-flex flex-wrap gap-2 mt-4">
            <a class="btn btn-primary" href="{{ route('login') }}">
                <i class="fa-solid fa-arrow-right-to-bracket me-2"></i>登录进入系统
            </a>
            <a class="btn btn-outline-light" href="#modules">
                <i class="fa-solid fa-layer-group me-2"></i>查看功能模块
            </a>
        </div>
        <div class="portal-hero-meta">
            <span><i class="fa-solid fa-database"></i>MySQL 8 + 多租户隔离</span>
            <span><i class="fa-solid fa-user-lock"></i>岗位级 RBAC 权限</span>
            <span><i class="fa-solid fa-box-archive"></i>静态资源本地托管</span>
        </div>
    </div>
</header>

<section class="portal-stats" id="overview">
    <div class="container">
        <div class="row g-3">
            @foreach ($metrics as $metric)
                <div class="col-6 col-md-4 col-lg-3">
                    <div class="stat-card">
                        <div class="stat-icon"><i class="fa-solid {{ $metric['icon'] }}"></i></div>
                        <div class="stat-value">{{ $metric['value'] }}<small>{{ $metric['unit'] }}</small></div>
                        <div class="stat-label">{{ $metric['label'] }}</div>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="portal-section" id="modules">
    <div class="container">
        <h2 class="portal-section-title">{{ count($modules) }}大功能模块</h2>
        <p class="portal-section-sub">覆盖电子厂从接单到交付、从物料到成本的主干业务，模块之间单据互相引用、数据自动流转。</p>
        <div class="row g-3">
            @foreach ($modules as $module)
                <div class="col-12 col-sm-6 col-lg-4">
                    <div class="module-card">
                        <div class="module-icon"><i class="fa-solid {{ $module['icon'] }}"></i></div>
                        <h3>{{ $module['name'] }}</h3>
                        <p>{{ $module['desc'] }}</p>
                        @foreach ($module['tags'] as $tag)
                            <span class="tag">{{ $tag }}</span>
                        @endforeach
                    </div>
                </div>
            @endforeach
        </div>
    </div>
</section>

<section class="portal-section alt" id="capabilities">
    <div class="container">
        <h2 class="portal-section-title">系统能力</h2>
        <p class="portal-section-sub">不只记录数据，更保证数据可追溯、可核对、可审计。</p>
        <div class="row g-3">
            <div class="col-12 col-md-4">
                <div class="cap-item">
                    <div class="cap-icon"><i class="fa-solid fa-user-lock"></i></div>
                    <h3>岗位级权限隔离</h3>
                    <p>用户绑定部门与岗位，岗位映射角色；无权限的菜单直接不出现，不做"看得见点不动"的假入口。</p>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="cap-item">
                    <div class="cap-icon"><i class="fa-solid fa-clock-rotate-left"></i></div>
                    <h3>单据全链路留痕</h3>
                    <p>主单与明细、审核与反审核、库存与总账联动，关键操作写入操作日志与域事件，事后可完整还原。</p>
                </div>
            </div>
            <div class="col-12 col-md-4">
                <div class="cap-item">
                    <div class="cap-icon"><i class="fa-solid fa-server"></i></div>
                    <h3>可自建的本地部署</h3>
                    <p>适配 Linux（openEuler 24.03 已实机验证）与 Windows，前端资源本地托管不依赖外网 CDN，内网即可稳定运行。</p>
                </div>
            </div>
        </div>
    </div>
</section>

<footer class="portal-footer">
    <div class="container">
        <div class="d-flex flex-wrap justify-content-between align-items-center gap-2">
            <div>
                <span class="footer-brand">DDWL-ERP</span>　电子厂管理系统
            </div>
            <div>
                <a href="{{ route('login') }}">登录系统</a>
                <span class="mx-2">·</span>
                <span>© {{ date('Y') }} DDWL-ERP</span>
            </div>
        </div>
    </div>
</footer>

<script src="{{ asset('js/bootstrap.bundle.min.js') }}"></script>
</body>
</html>