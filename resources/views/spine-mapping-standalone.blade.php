<!DOCTYPE html>
<html lang="zh-CN">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>脊柱-内脏神经映射系统 | 徒手医学原理</title>
    <!-- 引入 Tailwind CSS -->
    <script src="https://cdn.tailwindcss.com"></script>
    <!-- 引入 FontAwesome 图标 -->
    <link rel="stylesheet" href="https://cdnjs.cloudflare.com/ajax/libs/font-awesome/6.4.0/css/all.min.css">
    <!-- 引入 Google Fonts -->
    <link href="https://fonts.googleapis.com/css2?family=Noto+Sans+SC:wght@300;400;500;700&display=swap" rel="stylesheet">
    
    <script>
        tailwind.config = {
            theme: {
                extend: {
                    fontFamily: {
                        sans: ['"Noto Sans SC"', 'sans-serif'],
                    },
                    colors: {
                        parasympathetic: '#0ea5e9', // 蓝/青色代表副交感(休息/消化)
                        sympathetic: '#f97316',     // 橙色代表交感(战斗/逃跑)
                    }
                }
            }
        }
    </script>
    <style>
        body {
            background-color: #f8fafc;
            color: #334155;
        }
        
        .fade-in {
            animation: fadeIn 0.4s ease-out forwards;
        }

        @keyframes fadeIn {
            from { opacity: 0; transform: translateY(10px); }
            to { opacity: 1; transform: translateY(0); }
        }

        .spine-block {
            transition: all 0.3s ease;
        }
        
        .spine-block:hover {
            transform: translateX(5px);
        }

        /* 脊柱连接线 */
        .spine-container {
            position: relative;
        }
        .spine-container::before {
            content: '';
            position: absolute;
            left: 1.5rem; /* 居中对齐图标 */
            top: 2rem;
            bottom: 2rem;
            width: 4px;
            background-color: #e2e8f0;
            z-index: 0;
            border-radius: 2px;
        }
    </style>
</head>
<body class="min-h-screen p-4 md:p-8 font-sans">

    <div class="max-w-12xl mx-auto">
        <!-- 头部信息 -->
        <header class="text-center mb-10 fade-in">
            <h1 class="text-3xl md:text-4xl font-bold text-slate-800 mb-3 tracking-wide">
                <i class="fa-solid fa-bone text-indigo-500 mr-2"></i>{{ $spineMapping['title'] }}
            </h1>
            <p class="text-slate-500 max-w-2xl mx-auto text-sm md:text-base">
                {{ $spineMapping['description'] }}
            </p>
        </header>

        <div class="grid grid-cols-1 lg:grid-cols-12 gap-8 relative">
            
            <!-- 左侧：脊柱导航栏 (占据 4 列) -->
            <div class="lg:col-span-4 bg-white rounded-2xl shadow-sm border border-slate-100 p-6 fade-in">
                <h2 class="text-lg font-bold text-slate-700 mb-6 flex items-center">
                    <i class="fa-solid fa-network-wired mr-2 text-slate-400"></i> 选择脊柱节段
                </h2>
                
                <div class="spine-container space-y-4 relative z-10" id="spine-nav">
                    <!-- 导航按钮由 JS 动态生成 -->
                </div>
            </div>

            <!-- 右侧：详情展示面板 (占据 8 列) -->
            <div class="lg:col-span-8 bg-white rounded-2xl shadow-lg border border-slate-100 overflow-hidden fade-in relative min-h-[500px]">
                
                <!-- 顶部彩色装饰条 -->
                <div id="panel-header-color" class="h-2 bg-slate-300 w-full transition-colors duration-500"></div>
                
                <div class="p-8">
                    <!-- 标题与副标题 -->
                    <div class="mb-8 border-b border-slate-100 pb-6">
                        <div class="flex items-start justify-between">
                            <div>
                                <h2 id="panel-title" class="text-3xl font-bold text-slate-800 mb-2">选择左侧节段</h2>
                                <p id="panel-subtitle" class="text-slate-500 italic">查看对应的神经反射与器官映射</p>
                            </div>
                            <span id="nerve-badge" class="px-4 py-1.5 rounded-full text-sm font-semibold text-slate-600 bg-slate-100 hidden">
                                神经类型
                            </span>
                        </div>
                    </div>

                    <div id="content-area" class="hidden">
                        <div class="grid grid-cols-1 md:grid-cols-2 gap-8 mb-8">
                            
                            <!-- 支配器官 -->
                            <div class="bg-slate-50 rounded-xl p-5 border border-slate-100">
                                <h3 class="text-md font-bold text-slate-700 mb-4 flex items-center">
                                    <i class="fa-solid fa-heart-pulse mr-2 text-rose-400"></i> 主要支配器官
                                </h3>
                                <div id="organs-list" class="flex flex-wrap gap-2">
                                    <!-- 标签生成 -->
                                </div>
                            </div>

                            <!-- 常见症状 -->
                            <div class="bg-slate-50 rounded-xl p-5 border border-slate-100">
                                <h3 class="text-md font-bold text-slate-700 mb-4 flex items-center">
                                    <i class="fa-solid fa-triangle-exclamation mr-2 text-amber-400"></i> 关联功能性障碍
                                </h3>
                                <ul id="symptoms-list" class="space-y-2 text-sm text-slate-600 list-disc list-inside">
                                    <!-- 列表生成 -->
                                </ul>
                            </div>
                        </div>

                        <!-- 骨医干预逻辑 -->
                        <div class="bg-indigo-50/50 rounded-xl p-6 border border-indigo-100">
                            <h3 class="text-md font-bold text-indigo-900 mb-3 flex items-center">
                                <i class="fa-solid fa-hands-medical mr-2 text-indigo-500"></i> 徒手干预底层逻辑 (生理学依据)
                            </h3>
                            <p id="intervention-logic" class="text-indigo-800/80 text-sm leading-relaxed">
                                <!-- 逻辑文本 -->
                            </p>
                        </div>
                    </div>
                    
                    <!-- 初始占位提示 -->
                    <div id="empty-state" class="flex flex-col items-center justify-center h-64 text-slate-400">
                        <i class="fa-solid fa-hand-pointer text-4xl mb-4 opacity-50"></i>
                        <p>请点击左侧脊柱节段，探索深层人体网络。</p>
                    </div>

                </div>
            </div>
        </div>
        
        <!-- 底部说明 -->
        <div class="mt-8 text-center text-xs text-slate-400 fade-in">
            <p><i class="fa-solid fa-circle-info mr-1"></i> {{ $spineMapping['disclaimer'] }}</p>
        </div>
    </div>

    <script>
        // --- 核心数据配置 ---
        const spineData = @json($spineData);

        // --- DOM 元素引用 ---
        const navContainer = document.getElementById('spine-nav');
        const emptyState = document.getElementById('empty-state');
        const contentArea = document.getElementById('content-area');
        
        // 面板元素
        const pHeaderColor = document.getElementById('panel-header-color');
        const pTitle = document.getElementById('panel-title');
        const pSubtitle = document.getElementById('panel-subtitle');
        const pBadge = document.getElementById('nerve-badge');
        const pOrgans = document.getElementById('organs-list');
        const pSymptoms = document.getElementById('symptoms-list');
        const pLogic = document.getElementById('intervention-logic');

        let currentActiveId = null;

        // --- 初始化生成导航菜单 ---
        function initNav() {
            Object.values(spineData).forEach((data, index) => {
                const btn = document.createElement('button');
                btn.className = `spine-block w-full flex items-center p-4 rounded-xl text-left bg-white border-2 border-transparent hover:border-slate-200 shadow-sm relative z-10 transition-all duration-300`;
                btn.id = `nav-btn-${data.id}`;
                btn.onclick = () => selectRegion(data.id);

                // 根据类型设置图标颜色
                const iconColor = data.sysType === 'parasympathetic' ? 'text-sky-500' : 'text-orange-500';

                btn.innerHTML = `
                    <div class="flex-shrink-0 w-10 h-10 rounded-full bg-slate-50 flex items-center justify-center mr-4 border border-slate-100 shadow-inner">
                        <i class="fa-solid flex-shrink-0 ${data.icon} ${iconColor}"></i>
                    </div>
                    <div>
                        <h3 class="font-bold text-slate-800 text-[15px]">${data.title}</h3>
                        <p class="text-xs text-slate-500 mt-1">${data.nerveType.split(' ')[0]}</p>
                    </div>
                `;
                navContainer.appendChild(btn);
            });
        }

        // --- 处理点击与渲染逻辑 ---
        function selectRegion(id) {
            if (currentActiveId === id) return;
            currentActiveId = id;
            const data = spineData[id];

            // 1. 更新导航高亮状态
            document.querySelectorAll('.spine-block').forEach(el => {
                el.classList.remove('border-indigo-500', 'bg-indigo-50/30', 'shadow-md');
                el.classList.add('border-transparent');
            });
            const activeBtn = document.getElementById(`nav-btn-${id}`);
            activeBtn.classList.remove('border-transparent');
            activeBtn.classList.add('border-indigo-500', 'bg-indigo-50/30', 'shadow-md');

            // 2. 隐藏初始状态，显示内容区 (添加渐变动画效果)
            emptyState.classList.add('hidden');
            contentArea.classList.remove('hidden');
            
            // 重置动画
            contentArea.classList.remove('fade-in');
            void contentArea.offsetWidth; // 触发重排
            contentArea.classList.add('fade-in');

            // 3. 填充数据
            pTitle.innerText = data.title;
            pSubtitle.innerText = data.subtitle;

            // 神经徽章设置
            pBadge.classList.remove('hidden', 'bg-sky-100', 'text-sky-700', 'bg-orange-100', 'text-orange-700');
            if (data.sysType === 'parasympathetic') {
                pBadge.classList.add('bg-sky-100', 'text-sky-700');
                pHeaderColor.className = 'h-2 w-full transition-colors duration-500 bg-sky-500';
            } else {
                pBadge.classList.add('bg-orange-100', 'text-orange-700');
                pHeaderColor.className = 'h-2 w-full transition-colors duration-500 bg-orange-500';
            }
            pBadge.innerHTML = `<i class="fa-solid ${data.sysType === 'parasympathetic' ? 'fa-leaf' : 'fa-bolt'} mr-1"></i> ${data.nerveType}`;

            // 渲染器官列表
            pOrgans.innerHTML = data.organs.map(organ => `
                <span class="inline-flex items-center px-3 py-1.5 rounded-lg bg-white border border-slate-200 shadow-sm text-sm font-medium text-slate-700">
                    <i class="fa-solid ${organ.icon} mr-2 text-slate-400"></i> ${organ.name}
                </span>
            `).join('');

            // 渲染症状列表
            pSymptoms.innerHTML = data.symptoms.map(sym => `
                <li class="flex items-start">
                    <span class="mr-2 mt-1 text-[10px] text-amber-500"><i class="fa-solid fa-circle"></i></span>
                    ${sym}
                </li>
            `).join('');

            // 渲染逻辑
            pLogic.innerText = data.logic;
        }

        // 初始化
        document.addEventListener('DOMContentLoaded', () => {
            initNav();
            // 可选：默认展开第一项
            // selectRegion('cervical');
        });

    </script>
</body>
</html>
