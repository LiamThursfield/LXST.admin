function n(t){const r=Math.floor(t/3600),o=Math.floor(t/60)%60,a=String(t%60).padStart(2,"0");return r?`${r}:${String(o).padStart(2,"0")}:${a}`:`${o}:${a}`}export{n as c};
